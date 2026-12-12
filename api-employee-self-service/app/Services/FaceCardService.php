<?php

namespace App\Services;

use App\Models\TrnPDRModel;
use App\Support\HrisApi;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * The Face Card of mobile ESS, built here from the HRIS API v1 (full-api, the user 12-12-2026: "pindah ke api-ess"; before,
 * HRIS built it at hris-ess/facecard). The same data and rows as the HRIS report Facecard: personal data, the highest formal
 * education, performance appraisal and PDR of the last years, job history and job experience.
 *
 * Who sees whom stays the rule of HRIS (v1 employees/{nik}/visible): everyone of the data scope when an HRIS user of the
 * employee opens the Facecard menu; otherwise the employee and the people below them. PDR is ESS data (talent_development).
 */
class FaceCardService
{
	public const MENU = '/rpt_facecard';

	public const PARTS = ['employees', 'job_history', 'education', 'experience', 'pa', 'pdr'];

	/** years of PA and PDR when the HRIS Report Settings (fc_pa / fc_pdr) have none, as the HRIS Facecard */
	private const YEARS = 3;

	private ?array $visible = null;

	private ?array $settings = null;

	public function __construct(private string $nik)
	{
	}

	/** the viewer may see everyone of their data scope (Facecard menu in their HRIS User Group) */
	public function full(): bool
	{
		return $this->visible()['by'] === 'data_scope';
	}

	/** @return list<string> the NIKs the viewer may see, ordered by name. @throws RuntimeException */
	public function people(): array
	{
		return $this->visible()['employee_no'];
	}

	/** the NIK when the viewer may see this person, else null. @throws RuntimeException */
	public function person(string $nik): ?string
	{
		foreach ($this->people() as $n) {
			if ($n === $nik) {
				return $n;
			}
		}

		return null;
	}

	/**
	 * @param list<string> $niks
	 * @return list<array<string, mixed>> the rows of one part, in the shapes mobile ESS reads
	 * @throws RuntimeException
	 */
	public function rows(string $part, array $niks): array
	{
		if (!$niks) {
			return [];
		}

		return match ($part) {
			'employees' => $this->employees($niks),
			'job_history' => $this->jobHistory($niks),
			'education' => $this->education($niks),
			'experience' => $this->experience($niks),
			'pa' => $this->appraisal($niks),
			'pdr' => $this->pdr($niks),
		};
	}

	// ---- the parts ----

	private function employees(array $niks): array
	{
		$people = $this->batch('employees/batch', $niks);
		$byNik = [];
		foreach ($people as $e) {
			$byNik[(string) $e['employee_no']] = $e;
		}
		$ptkp = [];
		foreach ($this->batch('employees/ptkp', $niks) as $p) {
			$ptkp[(string) $p['employee_no']] = (string) $p['ptkp_code'];
		}
		$out = [];
		foreach ($niks as $nik) {
			$e = $byNik[$nik] ?? null;
			if (!$e) {
				continue;
			}
			// PTKP (marital status and dependants) only on the own card and for the HR viewers of the Facecard menu
			$own = $nik === $this->nik;
			$out[] = [
				'nik' => $nik,
				'nama' => (string) $e['full_name'],
				'nama_jabatan' => $e['job_title_name'] ?? $e['job_title_code'],
				'kode_jabatan' => $e['job_title_code'],
				'nama_lokasi' => $e['location_name'] ?? $e['location_code'],
				'tgl_lahir' => $e['birth_date'] ?? null,
				'tempat_lahir' => $e['birth_place'] ?? null,
				'tgl_bergabung' => $e['join_date'],
				'kode_tingkat_jabatan' => $e['job_level_code'],
				'nama_tingkat_jabatan' => $e['job_level_name'] ?? $e['job_level_code'],
				'kode_tipe_karyawan' => $e['employee_type_code'],
				'nama_tipe_karyawan' => $e['employee_type_name'] ?? $e['employee_type_code'],
				'ptkp' => $own || $this->full() ? ($ptkp[$nik] ?? null) : null,
				// My Info of mobile ESS: only on the own card
				'jenis_kelamin' => $own ? match ($e['gender'] ?? null) { 'M' => 'L', 'F' => 'P', default => null } : null,
				'email_pribadi' => $own ? ($e['personal_email'] ?? null) : null,
				'allow_access' => true,
			];
		}

		return $out;
	}

	/** the job history of the import: one row per period, the latest open */
	private function jobHistory(array $niks): array
	{
		$by = [];
		foreach ($this->batch('employees/job-history', $niks) as $r) {
			$by[(string) $r['employee_no']][] = $r;
		}
		$out = [];
		foreach ($by as $nik => $rows) {
			usort($rows, fn ($a, $b) => strcmp((string) ($b['effective_date'] ?? ''), (string) ($a['effective_date'] ?? '')));
			foreach ($rows as $i => $h) {
				$next = $i > 0 ? (string) ($rows[$i - 1]['effective_date'] ?? '') : '';
				$out[] = [
					'id' => (string) $h['id'],
					'nik' => (string) $nik,
					'tgl_awal' => $h['effective_date'] ?? null,
					'tgl_akhir' => $next !== '' ? date('Y-m-d', strtotime($next . ' -1 day')) : null,
					'nama_jabatan' => $h['job_title'] ?? null,
					'kode_tingkat_jabatan' => $h['job_level_code'] ?? null,
					'kode_tipe_karyawan' => $h['employee_type_code'] ?? null,
				];
			}
		}

		return $out;
	}

	/** the highest formal education (the row marked last, else the latest graduation) */
	private function education(array $niks): array
	{
		$by = [];
		foreach ($this->batch('employees/details', $niks, ['type' => 'education']) as $d) {
			if (($d['attributes']['tipe'] ?? '') !== 'Non Formal') {
				$by[(string) $d['employee_no']][] = $d;
			}
		}
		$out = [];
		foreach ($by as $nik => $rows) {
			$hi = collect($rows)->first(fn ($d) => ($d['attributes']['terakhir'] ?? '') === 'Yes')
				?? collect($rows)->sortByDesc(fn ($d) => (int) ($d['attributes']['lulus'] ?? 0))->first();
			$x = $hi['attributes'];
			$out[] = [
				'id' => (string) $hi['id'],
				'nik' => (string) $nik,
				'nama_pendidikan' => $x['jenjang'] ?? null,
				'nama_jurusan' => $x['jurusan'] ?? null,
				'nama_institusi' => $x['inst'] ?? $hi['name'],
				'tahun_awal' => $x['mulai_th'] ?? null,
				'tahun_akhir' => $x['lulus'] ?? null,
			];
		}

		return $out;
	}

	private function experience(array $niks): array
	{
		$out = [];
		foreach ($this->batch('employees/details', $niks, ['type' => 'work-experience']) as $d) {
			$x = $d['attributes'];
			$from = $x['mulai'] ?? $d['date_from'];
			$to = $x['akhir'] ?? $d['date_to'];
			$out[] = [
				'id' => (string) $d['id'],
				'nik' => (string) $d['employee_no'],
				'nama_jabatan' => $x['jab'] ?? null,
				'nama_perusahaan' => $x['pers'] ?? $d['name'],
				'tanggal_awal' => $from,
				'tanggal_akhir' => $to,
				'tahun_awal' => $from ? substr((string) $from, 0, 4) : null,
				'tahun_akhir' => $to ? substr((string) $to, 0, 4) : null,
			];
		}
		usort($out, fn ($a, $b) => strcmp((string) $b['tanggal_awal'], (string) $a['tanggal_awal']));

		return $out;
	}

	/** PDR of the last years, from talent_development.trn_pdr (ESS data); a database that cannot be read gives no PDR */
	private function pdr(array $niks): array
	{
		$years = $this->years('facecard_pdr_years');
		try {
			$rows = TrnPDRModel::whereIn('nik_staff', array_values(array_unique($niks)))->orderBy('nik_staff')->orderByDesc('year')
				->get(['id', 'nik_staff', 'year', 'predikat']);
		} catch (Throwable $e) {
			Log::warning('Face Card: PDR could not be read: ' . $e::class);

			return [];
		}
		$out = [];
		$count = [];
		foreach ($rows as $r) {
			$nik = (string) $r->nik_staff;
			if (($count[$nik] = ($count[$nik] ?? 0) + 1) <= $years) {
				$out[] = ['id' => (string) $r->id, 'nik_staff' => $nik, 'year' => (string) (int) $r->year, 'predikat' => (string) $r->predikat];
			}
		}

		return $out;
	}

	/**
	 * Every PA (rating) of these employees from HRIS, newest year first per employee: id, nik, year, performance. Used by the
	 * old PA point endpoints (sync/pa_point, pa_point_by_nik), which read the old "bsc" database until 12-12-2026.
	 */
	public function pa_points(array $niks): array
	{
		$out = [];
		foreach ($this->batch('employees/appraisals', array_values(array_unique(array_map('strval', $niks)))) as $r) {
			$out[] = ['id' => (string) $r['id'], 'nik' => (string) $r['employee_no'], 'year' => (string) ($r['year'] ?? ''), 'performance' => (string) ($r['rating'] ?? '')];
		}
		usort($out, fn ($a, $b) => [$a['nik'], (int) $b['year']] <=> [$b['nik'], (int) $a['year']]);

		return $out;
	}

	/** PA (rating) of the last years */
	private function appraisal(array $niks): array
	{
		$by = [];
		foreach ($this->batch('employees/appraisals', $niks) as $r) {
			$by[(string) $r['employee_no']][] = $r;
		}
		$years = $this->years('facecard_pa_years');
		$out = [];
		foreach ($by as $nik => $rows) {
			usort($rows, fn ($a, $b) => (int) ($b['year'] ?? 0) <=> (int) ($a['year'] ?? 0));
			foreach (array_slice($rows, 0, $years) as $r) {
				$out[] = ['id' => (string) $r['id'], 'nik' => (string) $nik, 'year' => (string) ($r['year'] ?? ''), 'performance' => $r['rating'] ?? null];
			}
		}

		return $out;
	}

	// ---- HRIS ----

	/** @return array{by: string, employee_no: list<string>} */
	private function visible(): array
	{
		if ($this->visible === null) {
			$data = HrisApi::get('employees/' . rawurlencode($this->nik) . '/visible', ['menu' => self::MENU])['data'] ?? [];
			$this->visible = ['by' => (string) ($data['by'] ?? 'team'), 'employee_no' => array_values(array_map('strval', $data['employee_no'] ?? []))];
		}

		return $this->visible;
	}

	private function years(string $key): int
	{
		$this->settings ??= HrisApi::get('report-settings')['data'] ?? [];

		return max(1, (int) ($this->settings[$key] ?? 0) ?: self::YEARS);
	}

	/** POST a per-employee path for many NIKs, 500 at a time; the rows of every chunk in order */
	private function batch(string $path, array $niks, array $body = []): array
	{
		$rows = [];
		foreach (array_chunk(array_values($niks), HrisApi::PAGE) as $chunk) {
			array_push($rows, ...(HrisApi::post($path, $body + ['employee_no' => $chunk])['data'] ?? []));
		}

		return $rows;
	}
}
