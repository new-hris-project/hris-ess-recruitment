<?php

namespace App\Hris;

use App\Support\HrisApi;
use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;

/**
 * full-api, option 2 (the user, 12-12-2026): api-ess keeps no copy of HRIS data and no cache. The ESS code still reads the
 * old table names (hrisv1.mst_biodata, hrisv1.trn_riwayat_posisi, ...) through the connection "hrisv1": an in-memory SQLite
 * database of this request only (the tables have no schema there: "hrisv1." is taken out of the SQL). Just before a query runs, the tables it names are filled from the HRIS API v1:
 *  - employees (mst_biodata and the four current history tables): only the employees the query asks by NIK, or the ones of
 *    one superior; any other query loads every employee once in the request;
 *  - masters, holidays, department/location pairs and the organization structure: the whole list, once in the request;
 *  - family, education, work experience, id cards: only for the NIKs (or ids) the query asks; never "all".
 * Every request (and every queue job) starts empty, so a change saved in HRIS is seen by the next request. Nothing is written
 * anywhere else; the data is gone when the request ends. HRIS not reachable = RuntimeException (no stale answer).
 */
class HrisLive
{
	public const DB = 'hrisv1';

	private ?PDO $pdo = null;

	/** table => true when created */
	private array $made = [];

	/** table => true when complete for this request */
	private array $whole = [];

	/** nik => true: employee rows loaded (or HRIS does not know it) */
	private array $employees = [];

	/** superior key "1|nik" => NIKs under them */
	private array $superiors = [];

	/** detail table => [nik => true] */
	private array $details = [];

	/** key hints of the query about to run: [table, column => values] (set by HrisLiveQuery) */
	private ?array $hint = null;

	private array $ctx = [];

	/**
	 * A query whose only placeholders are one `<table>.nik in (?, ...)` (latestOfMany of an eager load puts it in a joined
	 * subquery, where HrisLiveQuery does not see it): its bindings are the NIKs it asks.
	 */
	private static function ninHint(string $sql, array $bindings): ?array
	{
		if (!$bindings || !preg_match_all('/["`]?([a-z_0-9]+)["`]?\.["`]?nik["`]?\s+in\s*\(([?,\s]+)\)/i', $sql, $m) || count($m[0]) !== 1
			|| substr_count($m[2][0], '?') !== count($bindings) || substr_count($sql, '?') !== count($bindings)) {
			return null;
		}

		return ['table' => strtolower($m[1][0]), 'column' => 'nik', 'values' => array_map('strval', array_values($bindings))];
	}

	/** inside within(): employee tables hold every employee the caller needs (no "load all") */
	private int $within = 0;

	/**
	 * Run $fn (old raw SQL on the HRIS tables) after loading the employees of $niks: the employee tables count as complete
	 * for it, so the query is not a reason to ask HRIS for every employee.
	 */
	public function within(array $niks, callable $fn): mixed
	{
		$this->loadEmployees($niks);
		$this->within++;
		try {
			return $fn();
		} finally {
			$this->within--;
		}
	}

	/** where the next query comes from (HrisLiveQuery) */
	public function hint(?array $hint): void
	{
		$this->hint = $hint;
	}

	public function pdo(): PDO
	{
		if ($this->pdo === null) {
			$opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
			$this->pdo = method_exists(PDO::class, 'connect') ? PDO::connect('sqlite::memory:', null, null, $opts) : new PDO('sqlite::memory:', null, null, $opts);
			// MySQL functions the old HRIS queries use
			$fn = method_exists($this->pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
			$this->pdo->$fn('NOW', fn () => now('Asia/Jakarta')->format('Y-m-d H:i:s'), 0);
			$this->pdo->$fn('CURDATE', fn () => now('Asia/Jakarta')->format('Y-m-d'), 0);
			$part = fn (string $f) => fn ($d) => $d === null || $d === '' || str_starts_with((string) $d, '0000') ? null : (int) date($f, strtotime((string) $d));
			$this->pdo->$fn('YEAR', $part('Y'), 1);
			$this->pdo->$fn('MONTH', $part('n'), 1);
			$this->pdo->$fn('DAY', $part('j'), 1);
		}

		return $this->pdo;
	}

	/** fill the tables $sql names before it runs */
	public function prepare(string $sql, array $bindings = []): void
	{
		$hint = $this->hint ?? self::ninHint($sql, $bindings);
		$this->hint = null;
		// every HRIS table the SQL names, with or without "hrisv1." (a validation rule "hrisv1.<table>" arrives without it)
		$tables = array_filter(array_keys(HrisRows::TABLES), fn ($t) => preg_match('/(?<![a-z_0-9])' . $t . '(?![a-z_0-9])/i', $sql));
		foreach ($tables as $table) {
			$this->make($table);
			if (isset($this->whole[$table])) {
				continue;
			}
			if (in_array($table, HrisRows::EMPLOYEE, true)) {
				$this->employeesFor($hint, $sql);
			} elseif (isset(HrisRows::DETAILS[$table])) {
				$this->detailsFor($table, $hint);
			} elseif (in_array($table, HrisRows::PAIRS, true)) {
				// department/location, company/location and position rows come with the employees and slots that point at
				// them (HrisRows::employees / org): every query reaches them from there, so the whole lists are not asked
			} elseif (in_array($table, HrisRows::ORG, true)) {
				$this->org();
			} elseif (isset(HrisRows::MASTERS[$table])) {
				$this->master($table, $hint);
			} else {
				// trn_gaji_final: nobody reads it any more (TrnGajiFinalModel asks HRIS payroll/periods)
				$this->whole[$table] = true;
			}
		}
	}

	// ---- loading -------------------------------------------------------------------------------------------------

	private function employeesFor(?array $hint, string $sql): void
	{
		if ($hint && in_array($hint['table'], HrisRows::EMPLOYEE, true)) {
			if ($hint['column'] === 'nik') {
				$this->loadEmployees($hint['values']);
				return;
			}
			if ($hint['table'] === 'mst_biodata' && in_array($hint['column'], ['nik_superior_01', 'nik_superior_02'], true)) {
				$this->loadUnder((int) substr($hint['column'], -1), $hint['values']);
				return;
			}
		}
		if ($this->within === 0) {
			$this->allEmployees($sql);
		}
	}

	/** the employees of these NIKs (one call for the ones not loaded yet) */
	public function loadEmployees(array $niks): void
	{
		$want = array_values(array_unique(array_filter(array_map(fn ($n) => strtoupper(trim((string) $n)), $niks),
			fn ($n) => $n !== '' && strlen($n) <= 30 && !isset($this->employees[$n]))));
		foreach (array_chunk($want, 500) as $chunk) {
			$rows = HrisApi::post('employees/batch', ['employee_no' => $chunk])['data'] ?? [];
			$this->put(HrisRows::employees($rows), true);
			foreach ($chunk as $n) {
				$this->employees[$n] = true;
			}
		}
	}

	/** the employees whose superior_1 (or superior_2) is one of $bosses; their NIKs */
	public function loadUnder(int $level, array $bosses): array
	{
		$out = [];
		$want = [];
		foreach (array_unique(array_map('strval', $bosses)) as $boss) {
			if (isset($this->superiors[$level . '|' . $boss])) {
				array_push($out, ...$this->superiors[$level . '|' . $boss]);
			} else {
				$want[] = $boss;
			}
		}
		foreach (array_chunk($want, 200) as $chunk) {
			$rows = HrisApi::all('employees', ['status' => 'all', 'superior_' . $level => implode(',', $chunk)]);
			$this->put(HrisRows::employees($rows), true);
			foreach ($chunk as $boss) {
				$this->superiors[$level . '|' . $boss] = [];
			}
			foreach ($rows as $e) {
				$n = (string) $e['employee_no'];
				$this->employees[strtoupper($n)] = true;
				$boss = (string) ($e['superior_' . $level] ?? '');
				if (isset($this->superiors[$level . '|' . $boss])) {
					$this->superiors[$level . '|' . $boss][] = $n;
				}
				$out[] = $n;
			}
		}

		return array_values(array_unique($out));
	}

	/**
	 * Everyone under $nik at any depth (superior_1 or superior_2 is $nik or someone already under them), like the old
	 * map of mst_biodata by nik_superior_01 / _02; one call per level. Their NIKs.
	 */
	public function loadTeam(string $nik): array
	{
		$team = [];
		$front = [$nik];
		for ($depth = 0; $front && $depth < 30; $depth++) {
			$next = array_diff(array_merge($this->loadUnder(1, $front), $this->loadUnder(2, $front)), $team, [$nik]);
			$team = array_merge($team, $next);
			$front = array_values($next);
		}

		return array_values($team);
	}

	private function allEmployees(string $sql): void
	{
		if (isset($this->whole['mst_biodata'])) {
			return;
		}
		foreach (HrisRows::EMPLOYEE as $t) {
			$this->make($t);
		}
		Log::info('HRIS live: every employee loaded for ' . self::from($sql) . ' (' . (request()?->path() ?? 'console') . ')' . ' SQL ' . substr($sql, 0, 400));
		$rows = array_filter(HrisApi::all('employees', ['status' => 'all']), fn ($e) => !isset($this->employees[strtoupper((string) $e['employee_no'])]));
		$this->put(HrisRows::employees($rows), true);
		foreach (HrisRows::EMPLOYEE as $t) {
			$this->whole[$t] = true;
		}
	}

	private function detailsFor(string $table, ?array $hint): void
	{
		$niks = [];
		if ($hint && $hint['table'] === $table && in_array($hint['column'], ['nik', 'id'], true)) {
			// ids of these rows are NIK x 100 + sequence
			$niks = $hint['column'] === 'nik' ? $hint['values']
				: array_map(fn ($id) => (string) intdiv((int) $id, 100), array_filter($hint['values'], 'is_numeric'));
		} elseif ($hint && in_array($hint['table'], HrisRows::EMPLOYEE, true) && $hint['column'] === 'nik') {
			$niks = $hint['values'];
		}
		if ($niks === []) {
			throw new RuntimeException("HRIS live: $table is read without an employee (NIK or id)");
		}
		$this->loadDetails($table, $niks);
	}

	/** family / education / work experience / id cards of these NIKs */
	public function loadDetails(string $table, array $niks): void
	{
		$this->make($table);
		$want = array_values(array_unique(array_filter(array_map('strval', $niks), fn ($n) => $n !== '' && !isset($this->details[$table][$n]))));
		if ($want === []) {
			return;
		}
		$ctx = $this->detailContext($table, $want);
		$map = HrisRows::detailMapper($table, $ctx);
		$rows = [];
		foreach ($this->detailLists($table, $want) as $nik => $list) {
			foreach ($list as $d) {
				if ($row = $map((string) $nik, $d)) {
					$rows[] = ['id' => HrisRows::rid((string) $nik, (int) ($d['sequence'] ?? 0)), 'nik' => (string) $nik] + $row;
				}
			}
		}
		$this->put([$table => $rows], true);
		foreach ($want as $n) {
			$this->details[$table][$n] = true;
		}
	}

	/** nik => detail rows of HRIS; family / education / work experience 500 employees a call, id cards one call each (masked) */
	private function detailLists(string $table, array $niks): array
	{
		$type = HrisRows::DETAILS[$table];
		if ($type === 'id-cards') {
			return HrisApi::details($niks, $type);
		}
		$out = array_fill_keys($niks, []);
		foreach (array_chunk($niks, 500) as $chunk) {
			foreach (HrisApi::post('employees/details', ['type' => $type, 'all' => 1, 'employee_no' => $chunk])['data'] ?? [] as $d) {
				$out[(string) $d['employee_no']][] = $d;
			}
		}

		return $out;
	}

	/** every employee's rows of a detail table (offline download of a user who sees everyone) */
	public function loadAll(string $table): void
	{
		$this->make($table);
		if (isset($this->whole[$table])) {
			return;
		}
		$this->allEmployees('all ' . $table);
		$niks = array_map(fn ($r) => (string) $r[0], $this->pdo()->query('SELECT nik FROM mst_biodata')->fetchAll(PDO::FETCH_NUM));
		$this->loadDetails($table, $niks);
		$this->whole[$table] = true;
	}

	private function detailContext(string $table, array $niks): array
	{
		$lower = fn (string $t) => array_change_key_case(array_column(HrisRows::master($t, HrisApi::all('masters/' . HrisRows::MASTERS[$t]),
			fn () => []), 'kode', 'nama'), CASE_LOWER);
		if ($table === 'trn_pendidikan') {
			return ['schools' => $this->ctx['schools'] ??= $lower('mst_institusi_pendidikan'), 'majors' => $this->ctx['majors'] ??= $lower('mst_jurusan_pendidikan')];
		}
		if ($table !== 'trn_keluarga') {
			return [];
		}
		$this->ctx['relations'] ??= (function () {
			$out = [];
			foreach (HrisApi::all('masters/family-relations') as $r) {
				$sys = strtolower(trim((string) ($r['attributes']['sys_rel'] ?? '')));
				foreach ([$r['code'] ?? null, $r['name'] ?? null] as $k) {
					if ($k !== null && $k !== '') {
						$out[strtolower((string) $k)] = $sys ?: strtolower((string) $r['name']);
					}
				}
			}

			return $out;
		})();
		$this->ctx['marital'] ??= array_map(fn ($k) => $k, array_change_key_case(array_column(HrisRows::master('mst_status_pernikahan',
			HrisApi::all('masters/marital-statuses'), fn () => []), 'kode', 'nama'), CASE_LOWER)) + ['single' => 'MS001', 'married' => 'MS004', 'widowed' => 'MS002'];
		$this->loadEmployees($niks);
		$genders = [];
		$st = $this->pdo()->prepare('SELECT nik, jenis_kelamin FROM mst_biodata WHERE nik IN (' . implode(',', array_fill(0, count($niks), '?')) . ')');
		$st->execute(array_values($niks));
		foreach ($st->fetchAll(PDO::FETCH_NUM) as [$n, $g]) {
			$genders[(string) $n] = $g;
		}

		return ['relations' => $this->ctx['relations'], 'marital' => $this->ctx['marital'], 'genders' => $genders];
	}

	/** masters a query asks by code (a relation lookup); others are asked whole */
	private const BY_CODE = ['mst_agama', 'mst_bank', 'mst_department', 'mst_institusi_pendidikan', 'mst_jurusan_pendidikan', 'mst_kota',
		'mst_lokasi', 'mst_lokasi_grup', 'mst_negara', 'mst_perusahaan', 'mst_posisi', 'mst_provinsi', 'mst_status_pernikahan',
		'mst_tingkat_jabatan', 'mst_tipe_karyawan', 'mst_tipe_lokasi', 'mst_tipe_organisasi'];

	/** master codes already asked one by one: table => code => true */
	private array $codes = [];

	private function master(string $table, ?array $hint = null): void
	{
		$name = HrisRows::MASTERS[$table];
		// a lookup of a few codes (belongsTo / whereIn kode): only those records, several at once
		if ($hint && $hint['table'] === $table && $hint['column'] === 'kode' && in_array($table, self::BY_CODE, true) && count($hint['values']) <= 20) {
			$want = array_values(array_filter(array_unique($hint['values']), fn ($c) => $c !== '' && !isset($this->codes[$table][strtoupper($c)])));
			if ($want) {
				$this->put([$table => HrisRows::master($table, HrisApi::masterRecords($name, $want), fn () => [])], true);
				foreach ($want as $c) {
					$this->codes[$table][strtoupper($c)] = true;
				}
			}

			return;
		}
		$rows = HrisRows::master($table, HrisApi::all('masters/' . $name), fn () => HrisApi::all('masters/business-units'));
		$this->put([$table => $rows], true);
		$this->whole[$table] = true;
	}

	private function org(): void
	{
		foreach (HrisRows::ORG as $t) {
			$this->make($t);
		}
		$this->put(HrisRows::org(HrisApi::all('org/slots', ['history' => 1])), false);
		foreach (HrisRows::ORG as $t) {
			$this->whole[$t] = true;
		}
	}

	// ---- tables --------------------------------------------------------------------------------------------------

	private function make(string $table): void
	{
		if (isset($this->made[$table])) {
			return;
		}
		$cols = explode(',', HrisRows::TABLES[$table]);
		$defs = [];
		foreach ($cols as $i => $c) {
			$defs[] = '"' . $c . '" ' . (self::isInt($c) ? 'INTEGER' : ($c === 'gpa_score' ? 'NUMERIC' : 'TEXT COLLATE NOCASE')) . ($i === 0 ? ' PRIMARY KEY' : '');
		}
		// WITHOUT ROWID: rows come back in key order, like a MySQL table read without ORDER BY
		$this->pdo()->exec('CREATE TABLE "' . $table . '" (' . implode(', ', $defs) . ') WITHOUT ROWID');
		$this->made[$table] = true;
	}

	private static function isInt(string $c): bool
	{
		return $c === 'id' || str_starts_with($c, 'id_') || str_starts_with($c, 'is_') || str_starts_with($c, 'tahun_')
			|| in_array($c, ['aktif', 'tampil_regional', 'budget', 'horizontal', 'layer', 'bulan', 'check_so', 'hidup', 'allow_request_ptk'], true);
	}

	/** insert rows (table => rows); $replace: a newer row of the same key wins, else the first one stays */
	private function put(array $tables, bool $replace): void
	{
		$now = now('Asia/Jakarta')->format('Y-m-d H:i:s');
		foreach ($tables as $table => $rows) {
			$this->make($table);
			if ($rows === []) {
				continue;
			}
			$cols = explode(',', HrisRows::TABLES[$table]);
			$sql = 'INSERT OR ' . ($replace ? 'REPLACE' : 'IGNORE') . ' INTO "' . $table . '" ("' . implode('","', $cols) . '") VALUES ('
				. implode(',', array_fill(0, count($cols), '?')) . ')';
			$st = $this->pdo()->prepare($sql);
			foreach ($rows as $r) {
				$r += ['created_at' => $now, 'updated_at' => $now] + (HrisRows::DEFAULTS[$table] ?? []);
				$st->execute(array_map(fn ($c) => $r[$c] ?? null, $cols));
			}
		}
	}

	private static function from(string $sql): string
	{
		return preg_match('/from\s+["`]?' . self::DB . '["`]?\.["`]?([a-z_0-9]+)/i', $sql, $m) ? $m[1] : '?';
	}
}
