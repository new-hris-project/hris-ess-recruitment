<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * full-api: the HRIS masters from the HRIS API v1 (GET masters/{name}) instead of the hr_master tables. Asked by the old
 * table name; each row is an object with the old columns: kode, nama, aktif (1/0) and the record's attributes (most keep
 * the old column names; the ones that differ are copied under the old name, see ALIAS). Asked once
 * per request (full-api, option 2: no cache). The PTKP statuses are a fixed list (FIXED). Kecamatan, kop surat and logo come with the
 * HRIS masters of point B (12-12-2026). @throws \RuntimeException when HRIS cannot answer
 */
class HrisMasters
{
	public const NAMES = [
		'mst_agama' => 'religions', 'mst_bank' => 'banks', 'mst_department' => 'departments', 'mst_grup_bisnis' => 'business-groups',
		'mst_grup_tingkat_jabatan' => 'job-level-groups', 'mst_institusi_pendidikan' => 'schools', 'mst_jurusan_pendidikan' => 'majors',
		'mst_kota' => 'cities', 'mst_lokasi' => 'locations', 'mst_lokasi_grup' => 'location-groups', 'mst_negara' => 'countries',
		'mst_perusahaan' => 'companies', 'mst_posisi' => 'job-titles', 'mst_provinsi' => 'provinces',
		'mst_status_pernikahan' => 'marital-statuses', 'mst_tingkat_jabatan' => 'job-levels', 'mst_tipe_karyawan' => 'employee-types',
		'mst_tipe_lokasi' => 'location-types', 'mst_unit_bisnis' => 'business-units', 'mst_tipe_organisasi' => 'organization-types',
		// the payroll locations of a company (hr_transaksi.trn_detail_perusahaan): kode = company|location, attributes kode_perusahaan, kode_lokasi
		'trn_detail_perusahaan' => 'company-locations',
		// the public holidays (hr_transaksi.trn_hari_libur): tanggal, deskripsi
		'trn_hari_libur' => 'holidays',
		// full-api B (12-12-2026): the kecamatan of a candidate address, and the letterhead (kop surat + logo) of a company:
		// kode = company code, attributes kota_alamat_1, alamat_1, kota_alamat_2, alamat_2, show_alamat_di_kop, logo (data URI)
		'mst_kecamatan' => 'districts', 'mst_kop_surat' => 'letterheads',
	];

	/**
	 * Masters that are a fixed list in HRIS too, not a master of the API: the PTKP statuses (HRIS New Employee / PTKP use the same
	 * eight codes, config/hris_new_employee.php; names as hr_master.mst_tipe_ptkp had them).
	 */
	private const FIXED = [
		'mst_tipe_ptkp' => [
			'K/0' => 'Kawin, tanpa tanggungan', 'K/1' => 'Kawin, 1 tanggungan', 'K/2' => 'Kawin, 2 tanggungan', 'K/3' => 'Kawin, 3 tanggungan',
			'TK/0' => 'Tidak kawin, tanpa tanggungan', 'TK/1' => 'Tidak kawin, 1 tanggungan', 'TK/2' => 'Tidak kawin, 2 tanggungan', 'TK/3' => 'Tidak kawin, 3 tanggungan',
		],
	];

	/** old column => attribute of the API record, where the names differ */
	private const ALIAS = [
		'mst_tingkat_jabatan' => ['kode_grup_tingkat_jabatan' => 'kode_jl_group'],
		'mst_posisi' => ['kode_tingkat_jabatan_awal' => 'level_start', 'kode_tingkat_jabatan_akhir' => 'level_end'],
		'mst_tipe_karyawan' => ['is_ptk' => 'allow_ptk'],
		'mst_department' => ['parent' => 'parent_code'],
	];

	/** old columns that were 1/0 and come as Yes/No */
	private const FLAGS = ['is_kota_besar', 'tampil_regional', 'is_ptk', 'check_so', 'pkwt', 'show_alamat_di_kop'];

	/** @var array<string, Collection> within one request */
	private static array $memo = [];

	/**
	 * Masters that one screen needs together: asked in one call (GET masters-bundle) instead of one call per master (17-12-2026).
	 * ORG comes with the organization structure (HrisOrg::slots).
	 */
	public const ORG = ['mst_posisi', 'mst_department', 'mst_lokasi', 'mst_lokasi_grup', 'mst_perusahaan', 'mst_grup_bisnis', 'mst_unit_bisnis',
		'mst_tipe_karyawan', 'mst_grup_tingkat_jabatan', 'mst_tingkat_jabatan', 'trn_hari_libur'];
	public const ADDRESS = ['mst_kecamatan', 'mst_kota', 'mst_provinsi', 'mst_negara'];
	public const PERSON = ['mst_agama', 'mst_status_pernikahan', 'mst_negara', 'mst_provinsi', 'mst_jurusan_pendidikan', 'mst_bank'];

	/** The call for the ones of $tables not asked yet in this request, null when none is left. @return array{0: string, 1: array}|null */
	public static function bundle(array $tables): ?array
	{
		$names = [];
		foreach ($tables as $t) {
			if (!isset(self::$memo[$t]) && isset(self::NAMES[$t])) $names[] = self::NAMES[$t];
		}

		return $names ? ['masters-bundle', ['names' => implode(',', $names)]] : null;
	}

	/** Keeps the answer of bundle() for this request; null (HRIS without masters-bundle) = each master is asked alone, as before. */
	public static function keep(?array $answer): void
	{
		$tables = array_flip(self::NAMES);
		foreach ($answer['data'] ?? [] as $name => $rows) {
			if ($table = $tables[$name] ?? null) self::$memo[$table] = self::keyed($table, $rows);
		}
	}

	/** Asks $tables in one call, so that rows() of each of them needs no call of its own. */
	public static function need(array $tables): void
	{
		if ($call = self::bundle($tables)) self::keep(HrisApi::together(['m' => $call])['m']);
	}

	/**
	 * The names of a few codes without the whole lists: [table => codes] gives [table => [kode => nama]], in one call. A table
	 * already asked in this request is read from it. Nothing for a code HRIS does not know (the caller falls back to any()).
	 */
	public static function names(array $want): array
	{
		$out = $ask = $codes = [];
		foreach ($want as $table => $list) {
			if (isset(self::$memo[$table])) $out[$table] = array_filter(self::pluck($table, $list), 'filled');
			elseif (isset(self::NAMES[$table])) {
				$ask[self::NAMES[$table]] = $table;
				array_push($codes, ...array_map('strval', $list));
			}
		}
		if (!$ask) return $out;
		$got = HrisApi::together(['m' => ['masters-bundle', ['names' => implode(',', array_keys($ask)), 'codes' => implode(',', array_unique($codes))]]])['m'];
		foreach ($got['data'] ?? [] as $name => $rows) {
			foreach ($rows as $r) {
				$row = self::row($ask[$name], $r);
				if (filled($row['nama'])) $out[$ask[$name]][$row['kode']] = $row['nama'];
			}
		}

		return $out;
	}

	private static function keyed(string $table, array $rows): Collection
	{
		return collect($rows)->map(fn ($r) => (object) self::row($table, $r))->keyBy('kode');
	}

	/** Every row of the master, active and inactive. */
	public static function rows(string $table): Collection
	{
		if (isset(self::$memo[$table])) {
			return self::$memo[$table];
		}
		if (isset(self::FIXED[$table])) {
			$fixed = [];
			foreach (self::FIXED[$table] as $kode => $nama) $fixed[$kode] = (object) ['kode' => $kode, 'nama' => $nama, 'aktif' => 1];

			return self::$memo[$table] = collect($fixed);
		}
		$name = self::NAMES[$table] ?? throw new \InvalidArgumentException("HRIS API v1 has no master for $table");
		// full-api, option 2: asked from HRIS on every request, kept only within the request
		// the whole list in one answer, not one call per 500 rows
		self::need([$table]);

		return self::$memo[$table] ??= self::keyed($table, HrisApi::all('masters/' . $name));
	}

	public static function find(string $table, ?string $kode): ?object
	{
		return $kode === null || $kode === '' ? null : (self::rows($table)[$kode] ?? null);
	}

	/** what ->where('kode', $kode)->value($column) gave */
	public static function value(string $table, ?string $kode, string $column = 'nama')
	{
		return self::find($table, $kode)?->{$column} ?? null;
	}

	/** @return array<string, mixed> kode => $column of the codes given (pluck($column, 'kode')) */
	public static function pluck(string $table, iterable $kodes, string $column = 'nama'): array
	{
		$rows = self::rows($table);
		$out = [];
		foreach ($kodes as $k) {
			if ($k !== null && isset($rows[$k])) {
				$out[$k] = $rows[$k]->{$column} ?? null;
			}
		}

		return $out;
	}

	/**
	 * What DB::table(<table>)->where('aktif', 1)->[where]->orderBy('nama')->get(['kode', 'nama']) gave: the active rows as
	 * {kode, nama}, by name (case ignored, as the old collation), $where a filter on the full row. @return Collection<object>
	 */
	public static function list(string $table, ?callable $where = null, string $search = '', ?int $limit = null): Collection
	{
		$search = mb_strtolower(trim($search));
		$rows = self::rows($table)->filter(fn($r) => (int) $r->aktif === 1)
			->when($where !== null, fn($c) => $c->filter($where))
			->when($search !== '', fn($c) => $c->filter(fn($r) => str_contains(mb_strtolower((string) $r->nama), $search)))
			->sort(fn($x, $y) => strcmp(mb_strtolower((string) $x->nama), mb_strtolower((string) $y->nama)) ?: strcmp($x->kode, $y->kode))
			->values()
			->map(fn($r) => (object) ['kode' => $r->kode, 'nama' => $r->nama]);

		return $limit ? $rows->take($limit)->values() : $rows;
	}

	public static function has(string $table): bool
	{
		return isset(self::NAMES[$table]) || isset(self::FIXED[$table]);
	}

	/**
	 * $column of a code of any master the portal reads (kept for the old callers; the same as value() since every master comes
	 * from the HRIS API or is fixed).
	 */
	public static function any(string $table, ?string $kode, string $column = 'nama')
	{
		if ($kode === null || $kode === '') {
			return null;
		}

		// full-api: every master the portal reads is in the HRIS API (or fixed); an unknown table is a coding error
		return self::value($table, $kode, $column);
	}

	public static function exists(string $table, ?string $kode, array $where = []): bool
	{
		$row = self::find($table, $kode);
		if (!$row) {
			return false;
		}
		foreach ($where as $col => $val) {
			if ((string) ($row->{$col} ?? '') !== (string) $val) {
				return false;
			}
		}

		return true;
	}

	private static function row(string $table, array $r): array
	{
		$a = $r['attributes'] ?? [];
		$row = $a + ['kode' => (string) $r['code'], 'nama' => $r['name'] ?? ($a['nama'] ?? null), 'aktif' => ($r['active'] ?? true) ? 1 : 0];
		$row['kode'] = (string) $r['code'];
		$row['nama'] = $r['name'] ?? ($a['nama'] ?? null);
		$row['aktif'] = ($r['active'] ?? true) ? 1 : 0;
		foreach (self::ALIAS[$table] ?? [] as $old => $new) {
			$row[$old] = ($a[$new] ?? '') === '' ? ($old === 'parent' ? ($r['parent_code'] ?? null) : null) : $a[$new];
		}
		foreach (self::FLAGS as $f) {
			if (array_key_exists($f, $row) && !is_int($row[$f])) {
				// the old columns were 0/1 with 0 as default
				$row[$f] = in_array(strtolower(trim((string) $row[$f])), ['yes', '1', 'y', 'true'], true) ? 1 : 0;
			}
		}
		// LegacySync filled mst_perusahaan.inisial with the company code; HRIS has no initials of its own
		if ($table === 'mst_perusahaan') {
			$row['inisial'] = $row['kode'];
		}
		// the old tables had the names trimmed
		$row['nama'] = is_string($row['nama']) ? trim($row['nama']) : $row['nama'];
		foreach ($row as $k => $v) {
			if ($v === '') {
				$row[$k] = null;
			}
		}

		return $row;
	}

	/** tests */
	public static function forget(): void
	{
		self::$memo = [];
	}
}
