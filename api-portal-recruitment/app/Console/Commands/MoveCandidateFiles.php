<?php

namespace App\Console\Commands;

use App\Support\CandidateFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Moves every recruitment-process file stored before 2026-11-20 into api-hris's storage/candidate_process (App\Support\CandidateFiles):
 * from candidates (CVs, administration documents, C&B pay slips, signed offer letters, test answers) and from HR / payroll (test
 * briefs and results, MCU reports, uploaded offer letters, offering-letter signatures). Each file is copied to
 * <jenis>/<YYYY>/<MM>/<kode>_<microtime>.<ext> (the year and month of its old folder) and its row is pointed at the copy. A row whose
 * file is not on this server is reported and left as it is (it keeps being read from the old disk).
 *
 * Run it on the server that holds the files (the files are not in the shared DB). --dry-run only lists. The old files stay unless
 * --hapus-lama is given (then each one is deleted once its row points at the copy, in the same run).
 */
class MoveCandidateFiles extends Command
{
	protected $signature = 'recruitment:move-candidate-files {--dry-run : only list what would move} {--hapus-lama : delete each old file after its row points at the copy}';

	protected $description = 'Copy every recruitment-process file into api-hris storage/candidate_process and update their paths';

	/**
	 * [label, table, key, column, old disk, jenis, query of the candidate code per row]. Applicants before candidates, so a CV shared by
	 * both rows is copied once (named after the applicant) and both rows point at the same copy.
	 */
	private function sources(): array
	{
		$db = DB::connection('talent_recruitment');

		return [
			['CV (applicants)', 'trn_applied_candidate', 'kode', 'cv_url', 'cv', CandidateFiles::CV,
				fn() => $db->table('trn_applied_candidate')->whereNotNull('cv_url')->select('kode as id', 'kode', 'cv_url as path')],
			['CV (candidates)', 'trn_candidate', 'kode', 'cv_url', 'cv', CandidateFiles::CV,
				fn() => $db->table('trn_candidate')->whereNotNull('cv_url')->select('kode as id', DB::raw('coalesce(kode_applied_candidate, kode) as kode'), 'cv_url as path')],
			['Documents', 'trn_document_administration_item', 'id', 'file_url', 'document_administration', CandidateFiles::DOKUMEN,
				fn() => $db->table('trn_document_administration_item as i')->join('trn_document_administration as d', 'd.id', '=', 'i.id_document_administration')
					->whereNotNull('i.file_url')->select('i.id', 'd.kode_candidate as kode', 'i.file_url as path')],
			['Pay slips', 'trn_candidate_cnb_payslip', 'id', 'file_url', 'offering', CandidateFiles::SLIP_GAJI,
				fn() => $db->table('trn_candidate_cnb_payslip as p')->join('trn_candidate_cnb as c', 'c.id', '=', 'p.id_candidate_cnb')
					->whereNotNull('p.file_url')->select('p.id', 'c.kode_candidate as kode', 'p.file_url as path')],
			['Signed offer letters', 'trn_offering_proposal', 'id', 'signed_url', 'offering', CandidateFiles::OFFERING_TTD,
				fn() => $db->table('trn_offering_proposal as p')->join('trn_offering as o', 'o.id', '=', 'p.id_offering')
					->whereNotNull('p.signed_url')->select('p.id', 'o.kode_candidate as kode', 'p.signed_url as path')],
			['Test answers', 'trn_technical_test', 'id', 'jawaban_url', 'technical_test', CandidateFiles::JAWABAN_TES,
				fn() => $db->table('trn_technical_test')->whereNotNull('jawaban_url')->select('id', 'kode_candidate as kode', 'jawaban_url as path')],
			// from HR / payroll
			['Test briefs', 'trn_technical_test', 'id', 'brief_url', 'technical_test', CandidateFiles::BRIEF_TES,
				fn() => $db->table('trn_technical_test')->whereNotNull('brief_url')->select('id', 'kode_candidate as kode', 'brief_url as path')],
			['Test results', 'trn_technical_test_result', 'id', 'path', 'technical_test_result', CandidateFiles::HASIL_TES,
				fn() => $db->table('trn_technical_test_result')->whereNotNull('path')->select('id', 'kode_candidate as kode', 'path')],
			['MCU reports', 'trn_mcu', 'id', 'report_url', 'mcu', CandidateFiles::LAPORAN_MCU,
				fn() => $db->table('trn_mcu')->whereNotNull('report_url')->select('id', 'kode_candidate as kode', 'report_url as path')],
			['Offer letters (old flow)', 'trn_offering_proposal', 'id', 'letter_url', 'offering', CandidateFiles::OFFER_LETTER,
				fn() => $db->table('trn_offering_proposal as p')->join('trn_offering as o', 'o.id', '=', 'p.id_offering')
					->whereNotNull('p.letter_url')->select('p.id', 'o.kode_candidate as kode', 'p.letter_url as path')],
			['Letter signatures', 'trn_offering_proposal', 'id', 'ttd_url', 'offering', CandidateFiles::TANDA_TANGAN_SURAT,
				fn() => $db->table('trn_offering_proposal as p')->join('trn_offering as o', 'o.id', '=', 'p.id_offering')
					->whereNotNull('p.ttd_url')->select('p.id', 'o.kode_candidate as kode', 'p.ttd_url as path')],
			['User signatures', 'mst_tanda_tangan', 'nik', 'file_url', 'offering', CandidateFiles::TANDA_TANGAN,
				fn() => $db->table('mst_tanda_tangan')->select('nik as id', 'nik as kode', 'file_url as path')],
		];
	}

	public function handle(): int
	{
		$dry = (bool) $this->option('dry-run');
		$db = DB::connection('talent_recruitment');
		$target = Storage::disk(CandidateFiles::DISK);
		$this->line('Database: ' . $db->getDatabaseName());
		$this->line('Target: ' . $target->path(''));
		if ($dry) $this->warn('Dry run: nothing is copied or changed.');

		/** old disk + old path => new path, so a file shared by two rows is copied once */
		$copied = [];
		$toDelete = [];
		$summary = [];
		foreach ($this->sources() as [$label, $table, $key, $column, $oldDisk, $jenis, $query]) {
			$counts = ['moved' => 0, 'already' => 0, 'missing' => 0, 'shared' => 0];
			$old = Storage::disk($oldDisk);
			foreach ($query()->orderBy($key === 'id' ? 'id' : $key)->get() as $row) {
				if (CandidateFiles::isMoved($row->path)) {
					$counts['already']++;
					continue;
				}
				$ref = $oldDisk . ':' . $row->path;
				if (isset($copied[$ref])) {
					$counts['shared']++;
					if (!$dry) $db->table($table)->where($key, $row->id)->update([$column => $copied[$ref]]);
					continue;
				}
				if (!$old->exists($row->path)) {
					$counts['missing']++;
					$this->line("  missing: $label $row->id ($row->path)");
					continue;
				}

				preg_match('#(\d{4})/(\d{2})/#', $row->path, $m);
				$ext = strtolower(pathinfo($row->path, PATHINFO_EXTENSION)) ?: 'bin';
				$new = CandidateFiles::folder($jenis, $m[1] ?? null, $m[2] ?? null) . '/' . CandidateFiles::name((string) $row->kode, $ext);
				$counts['moved']++;
				if ($dry) {
					$this->line("  $label $row->id: $oldDisk/$row->path -> candidate_process/$new");
					$copied[$ref] = $new;
					continue;
				}

				$stream = $old->readStream($row->path);
				$written = $target->writeStream($new, $stream);
				if (is_resource($stream)) fclose($stream);
				if (!$written || $target->size($new) !== $old->size($row->path)) {
					$target->delete($new);
					$this->error("  copy failed: $label $row->id ($row->path); row left unchanged");
					$counts['moved']--;
					continue;
				}
				$db->table($table)->where($key, $row->id)->update([$column => $new]);
				$copied[$ref] = $new;
				$toDelete[$ref] = [$oldDisk, $row->path];
			}
			$summary[] = [$label, $counts['moved'], $counts['shared'], $counts['already'], $counts['missing']];
		}

		$this->table(['Files', $dry ? 'Would move' : 'Moved', 'Same file as another row', 'Already moved', 'Not on this server'], $summary);

		if (!$dry && $this->option('hapus-lama')) {
			foreach ($toDelete as [$disk, $path]) Storage::disk($disk)->delete($path);
			$this->info(count($toDelete) . ' old files deleted.');
		} elseif (!$dry && $toDelete) {
			$this->line('The old files are kept (storage of api-portal-recruitment: document_administration, offering, technical_test, mcu; api-hris: candidate_cv, technical_test). Delete those folders by hand once the files open from HRIS and the portal.');
		}

		return self::SUCCESS;
	}
}
