<?php

namespace App\Support;


/**
 * full-api: employees from the HRIS API v1 instead of hr_master.mst_biodata. The portal key may only search
 * (GET employees), a list of NIKs is one call with employee_no=a,b; asked once per request (no cache; the contract allows 5 minutes for
 * employee data). Rows have the old column names: nik, nama, email_kantor, tanggal_resign, nik_superior_01/_02, plus
 * aktif and the API record under 'api'. @throws \RuntimeException when HRIS cannot answer (callers show it as 503/500).
 */
class HrisPeople
{
	/** @var array<string, ?object> within one request */
	private static array $memo = [];

	/** One employee, or null when HRIS does not know the NIK. */
	public static function find(?string $nik): ?object
	{
		$nik = trim((string) $nik);
		if ($nik === '') {
			return null;
		}

		return self::many([$nik])[$nik] ?? null;
	}

	/** @return array<string, object> nik => row, only the NIKs HRIS knows */
	public static function many(iterable $niks): array
	{
		$niks = array_values(array_unique(array_filter(array_map(fn ($n) => trim((string) $n), is_array($niks) ? $niks : iterator_to_array($niks)))));
		$todo = [];
		foreach ($niks as $nik) {
			if (array_key_exists($nik, self::$memo)) {
				continue;
			}
			// full-api, option 2: asked from HRIS on every request, kept only within the request
			$todo[(string) $nik] = null;
		}
		if ($todo) {
			// one call for all of them (GET employees?employee_no=a,b), not one search per NIK (17-12-2026)
			foreach (array_chunk(array_map('strval', array_keys($todo)), 200) as $part) {
				foreach ($part as $nik) self::$memo[$nik] = null;
				foreach (HrisApi::get('employees', ['employee_no' => implode(',', $part), 'status' => 'all', 'per_page' => 500])['data'] ?? [] as $e) {
					if (in_array((string) ($e['employee_no'] ?? ''), $part, true)) self::$memo[(string) $e['employee_no']] = (object) self::row($e);
				}
			}
		}
		$out = [];
		foreach ($niks as $nik) {
			if (self::$memo[$nik] ?? null) {
				$out[$nik] = self::$memo[$nik];
			}
		}

		return $out;
	}

	/** @return array<string, string> nik => nama (what pluck('nama', 'nik') gave) */
	public static function names(iterable $niks): array
	{
		return array_map(fn ($r) => $r->nama, self::many($niks));
	}

	public static function name(?string $nik): ?string
	{
		return self::find($nik)?->nama;
	}

	/** Search by name or NIK; $activeOnly as the old "tanggal_resign null or later than today". @return object[] */
	public static function search(string $text, bool $activeOnly = true, int $limit = 20): array
	{
		$res = HrisApi::get('employees', ['q' => trim($text), 'status' => $activeOnly ? 'active' : 'all', 'per_page' => max(1, min($limit, 500))]);

		return array_map(fn ($e) => (object) self::row($e), $res['data'] ?? []);
	}

	/**
	 * Every active employee (status=active, all pages), asked from HRIS each request: for pickers that list and sort by name, which
	 * the search (ordered by employee_no) cannot do. @return object[]
	 */
	public static function active(): array
	{
		$rows = array_map(fn ($e) => self::row($e), HrisApi::all('employees', ['status' => 'active']));
		$out = array_map(fn ($r) => (object) $r, $rows);
		foreach ($out as $r) {
			self::$memo[$r->nik] ??= $r;
		}

		return $out;
	}

	/** Still employed on $day (Y-m-d, default today): no resign date, or the resign date later than that day. */
	public static function employed(object $row, ?string $day = null): bool
	{
		$day ??= now(resolve('app_timezone'))->toDateString();

		return $row->tanggal_resign === null || $row->tanggal_resign > $day;
	}

	private static function row(array $e): array
	{
		return ['nik' => (string) $e['employee_no'], 'nama' => (string) ($e['full_name'] ?? ''), 'email_kantor' => $e['office_email'] ?? null,
			'tanggal_resign' => $e['termination_date'] ?? null, 'nik_superior_01' => $e['superior_1'] ?? null, 'nik_superior_02' => $e['superior_2'] ?? null,
			'aktif' => ($e['status'] ?? '') === 'active', 'api' => $e];
	}

	/** tests */
	public static function forget(): void
	{
		self::$memo = [];
	}
}
