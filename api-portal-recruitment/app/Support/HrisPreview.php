<?php

namespace App\Support;

use App\Models\TrnOnboardingModel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

/**
 * Confirmation Data (the user, 2026-12-04): what Pass would send to HRIS, to check it before Pass. The same body as Pass
 * (HrisTransfer::build on the saved onboarding, Pass sends no body) per section, with HRIS's own stage 1 and 2 checks (they
 * only validate, nothing is saved), the names of the codes, what is missing, what is left out and what HRIS fills itself.
 * Nothing is sent as a draft and nothing is stored.
 */
class HrisPreview
{
	/** The sections in the order of the New Employee template. */
	public const SECTIONS = [
		'employee_profile' => 'Employee Profile', 'contact_information' => 'Contact Information', 'address' => 'Address',
		'family' => 'Family', 'formal_education' => 'Formal Education', 'identity_card' => 'Identity Card',
		'job_experience' => 'Job Experience', 'emergency_contact' => 'Emergency Contact', 'poh' => 'POH',
		'bank_account' => 'Bank Account', 'pph_status' => 'PPh 21 Status', 'salary' => 'Salary', 'bpjs_tk' => 'BPJS TK',
		'bpjs_kes' => 'BPJS Kesehatan', 'last_spt' => 'Last SPT Income',
	];

	/** Template columns Pass leaves empty because HRIS fills them from its mappings (HrisTransfer::build). */
	public const BY_HRIS = [
		'pph_status' => ['kode_kpp', 'id_pph_template', 'alamat_npwp'],
		'bpjs_tk' => ['kode_npp', 'kode_bpjs'],
		'bpjs_kes' => ['kode_npp', 'kode_bpjs'],
	];

	/** field => [hris|payroll, table]: the master (HRIS API v1) whose `nama` is shown next to a code. */
	private const MASTERS = [
		'kode_kota' => ['hris', 'mst_kota'], 'kode_agama' => ['hris', 'mst_agama'],
		'kode_negara' => ['hris', 'mst_negara'], 'kode_status_pernikahan' => ['hris', 'mst_status_pernikahan'],
		'kode_perusahaan' => ['hris', 'mst_perusahaan'], 'kode_lokasi_payroll' => ['hris', 'mst_lokasi'],
		'kode_lokasi_fisik' => ['hris', 'mst_lokasi'], 'kode_department' => ['hris', 'mst_department'],
		'kode_posisi' => ['hris', 'mst_posisi'], 'kode_tingkat_jabatan' => ['hris', 'mst_tingkat_jabatan'],
		'kode_tipe_karyawan' => ['hris', 'mst_tipe_karyawan'], 'kode_institusi' => ['hris', 'mst_institusi_pendidikan'],
		'kode_jurusan_pendidikan' => ['hris', 'mst_jurusan_pendidikan'], 'kode_provinsi' => ['hris', 'mst_provinsi'],
		'kode_bank' => ['hris', 'mst_bank'], 'kode_template_gaji' => ['payroll', 'mst_template_gaji'],
		'kode_komponen_gaji' => ['payroll', 'mst_komponen_gaji'],
	];

	/**
	 * @return array{sections: array, names: array, typed: array, missing: string[], dilewati: array, pasangan_belum_nikah: ?array, hris_check: array}
	 */
	public static function build(TrnOnboardingModel $onboarding, string $token): array
	{
		['payload' => $payload, 'missing' => $missing, 'dilewati' => $dilewati, 'pasangan_belum_nikah' => $konflik] = HrisTransfer::build($onboarding);
		$check = self::check($payload, $token);

		$sections = [];
		foreach (self::SECTIONS as $key => $title) {
			$sent = array_key_exists($key, $payload);
			$rows = $payload[$key] ?? [];
			if (!array_is_list($rows)) $rows = [$rows];
			$sections[] = [
				'key' => $key, 'title' => $title, 'sent' => $sent, 'rows' => $rows,
				'errors' => self::sectionErrors($key, $check['errors'][$key] ?? null), 'by_hris' => self::BY_HRIS[$key] ?? [],
			];
		}
		unset($check['errors']);

		// typed under "Others" (no master code): HRIS refuses it until HR picks the code in the candidate profile
		$detail = $onboarding->candidate?->detail;
		$typed = [];
		foreach (['kode_institusi' => 'kode_institusi_pendidikan', 'kode_jurusan_pendidikan' => 'kode_jurusan_pendidikan', 'kode_kota' => 'tempat_lahir'] as $field => $column) {
			$text = $detail?->{\App\Http\Requests\CandidateDetailRequest::OTHERS[$column]};
			if (blank($detail?->{$column}) && filled($text)) $typed[$field] = $text;
		}

		return ['sections' => $sections, 'names' => self::names($payload), 'typed' => $typed, 'missing' => $missing, 'dilewati' => $dilewati, 'pasangan_belum_nikah' => $konflik, 'hris_check' => $check];
	}

	/**
	 * HRIS's stage checks, as Pass runs them (stage 2 only with education or job experience); they validate without saving.
	 *
	 * @return array{ran: bool, ok: bool, message: ?string, errors: array}
	 */
	public static function check(array $payload, string $token): array
	{
		if (!config('recruitment.hris_api_url')) return ['ran' => false, 'ok' => false, 'message' => 'HRIS is not configured (HRIS_API_URL is empty).', 'errors' => []];

		$stages = ['/new_employee_form_validation_stage_1'];
		if (isset($payload['formal_education']) || isset($payload['job_experience'])) $stages[] = '/new_employee_form_validation_stage_2';
		$errors = [];
		$messages = [];
		try {
			foreach ($stages as $path) {
				[$code, $json] = HrisTransfer::send('POST', $path, $payload, $token);
				$failure = OnboardingFinalizer::hrisFailure($code, $json);
				if ($failure === null) continue;
				if (($failure['reason'] ?? null) !== 'hris_rejected') return ['ran' => false, 'ok' => false, 'message' => $failure['message'], 'errors' => []];
				$messages[] = $json['message'] ?? 'HRIS rejected the data.';
				foreach ((array) ($json['errors'] ?? []) as $section => $value) $errors[$section] = $value;
			}
		} catch (ConnectionException $e) {
			return ['ran' => false, 'ok' => false, 'message' => 'HRIS could not be reached.', 'errors' => []];
		}

		return ['ran' => true, 'ok' => !$messages, 'message' => $messages ? implode(' ', array_unique($messages)) : null, 'errors' => $errors];
	}

	/**
	 * Pure: HRIS's errors of one section as [{row (0-based, null = the section), messages}]: employee_profile is a list of messages,
	 * the other sections [row index => messages].
	 */
	public static function sectionErrors(string $key, mixed $value): array
	{
		if ($value === null || $value === []) return [];
		if (!is_array($value)) return [['row' => null, 'messages' => [(string) $value]]];
		if (array_is_list($value) && !array_filter($value, 'is_array')) {
			return [['row' => $key === 'employee_profile' ? 0 : null, 'messages' => array_map('strval', $value)]];
		}
		$out = [];
		foreach ($value as $row => $messages) {
			$out[] = ['row' => is_numeric($row) ? (int) $row : null, 'messages' => array_map('strval', array_values(array_filter((array) $messages, 'is_scalar')))];
		}

		return $out;
	}

	/** [field => [code => name]] for the codes in the body that have a master, plus bpjs_kes.additional_family (family row => name). */
	private static function names(array $payload): array
	{
		$codes = [];
		foreach ($payload as $rows) {
			foreach (array_is_list($rows) ? $rows : [$rows] as $row) {
				foreach ((array) $row as $field => $value) {
					if (isset(self::MASTERS[$field]) && is_scalar($value) && $value !== '') $codes[$field][(string) $value] = true;
				}
			}
		}
		$names = [];
		foreach ($codes as $field => $set) {
			[$db, $table] = self::MASTERS[$field];
			// full-api: the HRIS masters and the payroll masters (template gaji, komponen gaji) from the HRIS API v1
			$names[$field] = $db === 'payroll'
				? array_filter(array_combine(array_keys($set), array_map(fn($k) => (string) PayrollRates::name($table, (string) $k), array_keys($set))), fn($n) => $n !== '')
				: (HrisMasters::has($table) ? array_map(fn($n) => (string) $n, HrisMasters::pluck($table, array_keys($set))) : []);
		}
		$family = $payload['family'] ?? [];
		foreach ($payload['bpjs_kes'][0]['additional_family'] ?? [] as $index) {
			$names['additional_family'][(string) $index] = $family[$index]['nama'] ?? '?';
		}

		return $names;
	}
}
