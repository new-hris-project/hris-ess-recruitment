<?php

namespace App\Support;

/**
 * Salary by Criteria of a candidate, as api-hris KriteriaGajiModel::upah_by_kriteria matches it for a new employee (flag
 * is_new_employee, nothing before the change): only active headers marked is_new_employee and in force on the date; a header of type
 * before, or with a key ending in _before, is skipped (a new employee has no before); a condition part (a!=b, a=b, joined by && and ||,
 * a location compared by its province) only has to be true and is not part of the nilai; the nilai is the header's other keys in order
 * (`;` joined), each part either the candidate's value or the wildcard (NULL), and per header only the matches with the fewest (NULL)
 * parts count. jumlah_penerima_bpc needs the family of an NIK, which a candidate has not, so such a header does not apply.
 *
 * The attributes come from the candidate and the PTK (CnbProposalGenerator::generate).
 *
 * full-api (12-12-2026): values() asks HRIS (API v1 POST payroll/criteria-amounts, scope payroll.criteria): HRIS matches its Salary by
 * Criteria for a job that is not an employee yet with the rule of its payroll and New Employee (the row with the most own values;
 * Paid from Salary Decision = not for a new hire), so the C&B proposal shows what HRIS will pay. The pure functions below (the old
 * api-hris matching) stay for their tests; they no longer read payroll_2026.
 */
class SalaryCriteria
{
	public const NILAI_NULL = '(NULL)';

	/** full-api: the criteria HRIS names (API v1 payroll/criteria-amounts, matched) => the old input names of the sheet's label */
	private const INPUTS = [
		'company' => 'kode_perusahaan', 'location' => 'kode_lokasi_fisik', 'payroll_location' => 'kode_lokasi_payroll', 'department' => 'kode_department',
		'title' => 'kode_posisi', 'level' => 'kode_tingkat_jabatan', 'type' => 'kode_tipe_karyawan', 'grade' => 'golongan',
		'location_group' => 'kode_lokasi_grup', 'payroll_location_group' => 'kode_lokasi_grup', 'location_type' => 'kode_tipe_lokasi',
		'business_unit' => 'kode_unit_bisnis',
	];

	/** Employee type of an acting employee: every header reads the attributes after the change (api-hris TIPE_ACTING). */
	private const TIPE_ACTING = 'ACT';

	/**
	 * [kode => {jumlah (the matches added up), kriteria: [{input, nilai}] (the parts of the match that are not (NULL)), prorate}] for the
	 * components in $codes that matched; a component without a match is left out.
	 *
	 * @param array<string, ?string> $input  kode_perusahaan, kode_lokasi_payroll, kode_lokasi_fisik, kode_posisi, kode_department,
	 *                                       kode_tipe_karyawan, kode_tingkat_jabatan, kode_provinsi (the point of hire)
	 */
	public static function values(array $codes, array $input, string $date): array
	{
		if (!$codes) return [];
		$s = fn(string $k): ?string => filled($input[$k] ?? null) ? (string) $input[$k] : null;
		$res = HrisApi::post('payroll/criteria-amounts', [
			'date' => $date, 'salary_items' => array_values(array_unique(array_map('strval', $codes))),
			'job' => ['company_code' => $s('kode_perusahaan'), 'location_code' => $s('kode_lokasi_fisik'), 'payroll_location_code' => $s('kode_lokasi_payroll'),
				'department_code' => $s('kode_department'), 'job_title_code' => $s('kode_posisi'), 'job_level_code' => $s('kode_tingkat_jabatan'),
				'employee_type_code' => $s('kode_tipe_karyawan'), 'point_of_hire' => $s('kode_provinsi')],
		]);
		$out = [];
		foreach ($res['data']['items'] ?? [] as $item) {
			$kriteria = [];
			foreach ($item['matched'] ?? [] as $m) {
				$part = ['input' => self::INPUTS[$m['criterion']] ?? $m['criterion'], 'nilai' => (string) $m['value']];
				if (!in_array($part, $kriteria, true)) $kriteria[] = $part;
			}
			$out[(string) $item['code']] = ['jumlah' => (float) $item['amount'], 'kriteria' => $kriteria, 'prorate' => (bool) ($item['prorate'] ?? false)];
		}

		return $out;
	}

	/**
	 * Pure: what a header needs to be matched, or null when it does not apply to the candidate: {parts: the value keys in order,
	 * candidates: [nilai => number of (NULL) parts]}. $province gives the province of a location code (conditions on kode_lokasi*).
	 */
	public static function plan(array $header, array $input, callable $province): ?array
	{
		$tables = self::split($header['tabel_referensi'] ?? null);
		$inputs = self::split($header['input_referensi'] ?? null);
		if (count($tables) !== count($inputs)) return null;

		// a new employee has nothing before: a header of type before (unless the candidate is acting) or a _before key does not apply
		$acting = strtoupper(trim((string) ($input['kode_tipe_karyawan'] ?? ''))) === self::TIPE_ACTING;
		if (!$acting && ($header['type'] ?? 'after') === 'before') return null;
		foreach ($inputs as $key) {
			foreach (preg_split('/!=|=|&&|\|\|/', $key) as $side) {
				if (str_ends_with(trim($side), '_before')) return null;
			}
		}
		$attributes = $input;
		foreach ($input as $key => $value) $attributes[$key . '_after'] = $value;

		$parts = [];
		foreach ($inputs as $key) {
			if (self::isCondition($key)) {
				if (!self::conditionMet($key, $attributes, $province)) return null;
				continue;
			}
			// the people a Bantuan Perjalanan Cuti covers come from the family of an NIK: a candidate has none (0 = not eligible)
			if ($key === 'jumlah_penerima_bpc') return null;
			$parts[] = $key;
		}

		return ['parts' => $parts, 'candidates' => self::nilaiCandidates($parts, $attributes)];
	}

	/**
	 * Pure: every nilai the attributes can match for $parts in order, each part the value or (NULL): [nilai => number of (NULL) parts].
	 * A part the candidate has no value for can only be (NULL).
	 */
	public static function nilaiCandidates(array $parts, array $attributes): array
	{
		$candidates = ['' => 0];
		foreach ($parts as $i => $key) {
			$value = isset($attributes[$key]) && is_scalar($attributes[$key]) ? trim((string) $attributes[$key]) : '';
			$next = [];
			foreach ($candidates as $nilai => $wildcards) {
				$prefix = $i === 0 ? '' : $nilai . ';';
				if ($value !== '') $next[$prefix . $value] = $wildcards;
				$next[$prefix . self::NILAI_NULL] = $wildcards + 1;
			}
			$candidates = $next;
		}

		return $candidates;
	}

	/**
	 * Pure: the matches per component from the plans (by header id) and the details found ({id_kriteria_gaji, nilai, upah}): per header
	 * only the details with the fewest (NULL) parts (nilai compared without letter case, as the database does), added up per component.
	 */
	public static function pick(array $plans, array $details): array
	{
		$wildcards = [];
		foreach ($plans as $id => $plan) {
			foreach ($plan['candidates'] as $nilai => $n) {
				$key = mb_strtolower((string) $nilai);
				$wildcards[$id][$key] = min($wildcards[$id][$key] ?? $n, $n);
			}
		}
		$fewest = [];
		foreach ($details as $d) {
			$n = $wildcards[$d['id_kriteria_gaji']][mb_strtolower((string) $d['nilai'])] ?? null;
			if ($n !== null) $fewest[$d['id_kriteria_gaji']] = min($fewest[$d['id_kriteria_gaji']] ?? $n, $n);
		}

		$out = [];
		foreach ($details as $d) {
			$id = $d['id_kriteria_gaji'];
			$n = $wildcards[$id][mb_strtolower((string) $d['nilai'])] ?? null;
			if ($n === null || $n !== $fewest[$id]) continue;
			$header = $plans[$id]['header'];
			$kode = $header['kode'];
			$out[$kode] ??= ['jumlah' => 0.0, 'kriteria' => [], 'prorate' => (bool) ($header['prorate'] ?? false)];
			$out[$kode]['jumlah'] += (float) $d['upah'];
			foreach (explode(';', (string) $d['nilai']) as $i => $value) {
				$key = $plans[$id]['parts'][$i] ?? null;
				if ($key === null || strcasecmp(trim($value), self::NILAI_NULL) === 0) continue;
				$part = ['input' => preg_replace('/_after$/', '', $key), 'nilai' => trim($value)];
				if (!in_array($part, $out[$kode]['kriteria'], true)) $out[$kode]['kriteria'][] = $part;
			}
		}

		return $out;
	}

	/** Pure: a part of input_referensi that is a condition (a!=b, a=b, with && / ||), not a value. */
	public static function isCondition(string $part): bool
	{
		return str_contains($part, '=') || str_contains($part, '&&') || str_contains($part, '||');
	}

	/**
	 * Pure: whether a condition holds: OR groups (||) of AND atoms (&&), && binding tighter, no parentheses; an atom is left != right or
	 * left = right, compared without letter case, false when either side is missing; a kode_lokasi* side is its province. Not valid = false.
	 */
	public static function conditionMet(string $condition, array $attributes, callable $province): bool
	{
		foreach (explode('||', $condition) as $group) {
			$all = true;
			foreach (explode('&&', $group) as $atom) {
				if (!preg_match('/^\s*(\w+)\s*(!=|=)\s*(\w+)\s*$/', $atom, $m)) return false;
				if (!self::atomMet($m[1], $m[2], $m[3], $attributes, $province)) $all = false;
			}
			if ($all) return true;
		}

		return false;
	}

	private static function atomMet(string $left, string $operator, string $right, array $attributes, callable $province): bool
	{
		$value = function (string $key) use ($attributes, $province): string {
			$v = isset($attributes[$key]) && is_scalar($attributes[$key]) ? trim((string) $attributes[$key]) : '';
			if ($v === '' || !str_starts_with($key, 'kode_lokasi')) return $v;

			return (string) ($province($v) ?? '');
		};
		$l = $value($left);
		$r = $value($right);
		if ($l === '' || $r === '') return false;
		$same = strtolower($l) === strtolower($r);

		return $operator === '=' ? $same : !$same;
	}

	/** Pure: the ; separated parts of a value, trimmed, empty ones left out. */
	public static function split(?string $value): array
	{
		return array_values(array_filter(array_map('trim', explode(';', $value ?? '')), fn($part) => $part !== ''));
	}
}
