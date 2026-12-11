<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * full-api: the HRIS masters from the HRIS API v1 (GET masters/{name}) instead of the hr_master tables. Asked by the old
 * table name; each row is an object with the old columns: kode, nama, aktif (1/0) and the record's attributes (most keep
 * the old column names; the ones that differ are copied under the old name, see ALIAS). Kept 5 minutes
 * (Cache-Control max-age=300 of the API). Masters HRIS does not give (kecamatan, tipe_ptkp, kop surat, logo, shift) are
 * not here: they still wait for the colleague's part. @throws \RuntimeException when HRIS cannot answer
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
	];

	/** old column => attribute of the API record, where the names differ */
	private const ALIAS = [
		'mst_tingkat_jabatan' => ['kode_grup_tingkat_jabatan' => 'kode_jl_group'],
		'mst_posisi' => ['kode_tingkat_jabatan_awal' => 'level_start', 'kode_tingkat_jabatan_akhir' => 'level_end'],
		'mst_tipe_karyawan' => ['is_ptk' => 'allow_ptk'],
		'mst_department' => ['parent' => 'parent_code'],
	];

	/** old columns that were 1/0 and come as Yes/No */
	private const FLAGS = ['is_kota_besar', 'tampil_regional', 'is_ptk', 'check_so', 'pkwt'];

	/** @var array<string, Collection> within one request */
	private static array $memo = [];

	/** Every row of the master, active and inactive. */
	public static function rows(string $table): Collection
	{
		$name = self::NAMES[$table] ?? throw new \InvalidArgumentException("HRIS API v1 has no master for $table");
		if (isset(self::$memo[$table])) {
			return self::$memo[$table];
		}
		$rows = Cache::get('hris-api:master:' . $name);
		if ($rows === null) {
			$rows = array_map(fn ($r) => self::row($table, $r), HrisApi::all('masters/' . $name));
			Cache::put('hris-api:master:' . $name, $rows, 300);
		}

		return self::$memo[$table] = collect($rows)->map(fn ($r) => (object) $r)->keyBy('kode');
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
		return isset(self::NAMES[$table]);
	}

	/**
	 * $column of a code of any master: from the API when HRIS gives the master, else still from the old hr_master table (the
	 * masters that wait for the colleague: kecamatan, tipe_ptkp, ...).
	 */
	public static function any(string $table, ?string $kode, string $column = 'nama')
	{
		if ($kode === null || $kode === '') {
			return null;
		}

		return self::has($table) ? self::value($table, $kode, $column)
			: \Illuminate\Support\Facades\DB::table(resolve('db_prefix') . resolve('db_hr_master') . $table)->where('kode', $kode)->value($column);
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
