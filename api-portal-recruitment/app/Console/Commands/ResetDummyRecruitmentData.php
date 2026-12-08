<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the recruitment data of the dummy / dev server so every PTK and candidate starts with a recruitment template (spec
 * 2026-10-22-recruitment-process-template-design.md; the user allowed it on 2026-10-22, the data is test data). Removes, children
 * first: the candidate accounts and their tokens, every step table, the candidates and applicants, the talent pool, the job
 * vacancies, the PTKs with their approvers, languages and history, the "E2E ..." recruitment templates, and every file on the
 * private disks. Masters (reasons, documents, labs, criteria, company letter details, other templates) stay.
 * Never on production. --pretend only counts. Without --force it asks first.
 */
class ResetDummyRecruitmentData extends Command
{
	protected $signature = 'recruitment:reset-dummy {--pretend : only count what would be deleted} {--force : do not ask}';

	protected $description = 'Delete every candidate, applicant, PTK and uploaded file of the dummy server (test data)';

	/** Children before parents. */
	private const TABLES = [
		'trn_candidate_password_reset', 'trn_candidate_personal_access_token', 'trn_candidate_account',
		'trn_interview_score', 'trn_interview_interviewer', 'trn_interview',
		'trn_mcu',
		'trn_onboarding',
		'trn_offering_proposal_history', 'trn_offering_proposal_allowance', 'trn_offering_proposal',
		// the C&B form moved from the offering to the candidate (migration 2026_11_11_000001): both sets are listed, so the reset
		// works before and after that migration; a table that does not exist is skipped
		'trn_offering_payslip', 'trn_offering_cnb_item', 'trn_offering_cnb', 'trn_offering',
		'trn_candidate_cnb_payslip', 'trn_candidate_cnb_item', 'trn_candidate_cnb',
		'trn_document_administration_item', 'trn_document_administration',
		'trn_technical_test',
		'trn_candidate_form', 'trn_candidate_step', 'trn_candidate_history',
		'trn_candidate_detail', 'trn_candidate_family', 'trn_candidate_job_experience', 'trn_candidate_reference', 'trn_candidate_training',
		'trn_candidate', 'trn_applied_candidate', 'trn_talent_pool',
		'trn_job_vacancy',
		'trn_talent_request_history', 'trn_talent_request_bahasa', 'trn_talent_request_approver', 'trn_talent_request',
	];

	/** Templates made by the e2e suites; removed after the PTKs that used them. */
	private const TEST_TEMPLATES = "nama LIKE 'E2E %'";

	private const DISKS = ['cv', 'technical_test', 'mcu', 'document_administration', 'offering', 'candidate_process'];

	public function handle(): int
	{
		if (app()->environment('production')) {
			$this->error('Refused: this deletes recruitment data and never runs on production.');
			return self::FAILURE;
		}

		$db = DB::connection('talent_recruitment');
		$this->line('Database: ' . $db->getDatabaseName());
		// tables that do not exist (the C&B form before or after its migration) are skipped
		$tables = array_values(array_filter(self::TABLES, fn(string $table) => $db->getSchemaBuilder()->hasTable($table)));
		$counts = [];
		foreach ($tables as $table) $counts[$table] = $db->table($table)->count();
		$templates = $db->table('mst_recruitment_template')->whereRaw(self::TEST_TEMPLATES)->pluck('kode')->all();
		$files = collect(self::DISKS)->mapWithKeys(fn($disk) => [$disk => count(Storage::disk($disk)->allFiles())])->all();

		$this->table(['table', 'rows'], collect($counts)->map(fn($n, $table) => [$table, $n])->values()->all());
		$this->line('E2E recruitment templates: ' . count($templates) . ($templates ? ' (' . implode(', ', $templates) . ')' : ''));
		$this->line('Files: ' . collect($files)->map(fn($n, $disk) => "$disk $n")->implode(', '));

		if ($this->option('pretend')) {
			$this->info('Pretend: nothing deleted.');
			return self::SUCCESS;
		}
		if (!$this->option('force') && !$this->confirm('Delete all of this?')) return self::FAILURE;

		$db->transaction(function () use ($db, $templates, $tables) {
			// self references first, so the rows can go in any order
			$db->table('trn_interview')->update(['kode_interview_sebelumnya' => null]);
			$db->table('trn_mcu')->update(['id_mcu_sebelumnya' => null]);
			foreach ($tables as $table) $db->table($table)->delete();
			if ($templates) {
				$db->table('mst_recruitment_template_so_detail')->whereIn('kode_template', $templates)->delete();
				// steps and forms go with the template (ON DELETE CASCADE)
				$db->table('mst_recruitment_template')->whereIn('kode', $templates)->delete();
			}
		});

		// files only after the rows are gone, so a failed delete leaves both
		foreach (self::DISKS as $disk) {
			$storage = Storage::disk($disk);
			foreach ($storage->allFiles() as $file) {
				if (basename($file) !== '.gitignore') $storage->delete($file);
			}
			foreach (array_reverse($storage->allDirectories()) as $directory) $storage->deleteDirectory($directory);
		}

		$this->info('Done: ' . array_sum($counts) . ' rows, ' . count($templates) . ' templates and ' . array_sum($files) . ' files deleted.');

		return self::SUCCESS;
	}
}
