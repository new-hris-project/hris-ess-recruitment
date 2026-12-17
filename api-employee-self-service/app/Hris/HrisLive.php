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

	/** nik => true: superiors of the loaded employees */
	private array $bosses = [];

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
		$masters = [];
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
				$masters[] = $table;
			} else {
				// trn_gaji_final: nobody reads it any more (TrnGajiFinalModel asks HRIS payroll/periods)
				$this->whole[$table] = true;
			}
		}
		if ($masters) {
			// after the employees of the query: their codes tell which master records it can reach
			$this->masters($masters, $hint, $this->ofEmployees($tables, $hint));
		}
	}

	/**
	 * A query that reaches the masters only from the employees it asks (from mst_biodata or the history tables, by NIK or inside
	 * within()): the masters of those employees are enough, not the whole lists.
	 */
	private function ofEmployees(array $tables, ?array $hint): bool
	{
		return !isset($this->whole['mst_biodata']) && !array_intersect($tables, HrisRows::ORG) && array_intersect($tables, HrisRows::EMPLOYEE)
			&& ($this->within > 0 || ($hint && in_array($hint['table'], HrisRows::EMPLOYEE, true) && in_array($hint['column'], ['nik', 'nik_superior_01', 'nik_superior_02'], true)));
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
		if ($want) {
			// the superiors of the employees already loaded come along: lists ask them next (approver names)
			$also = array_values(array_filter(array_diff(array_keys($this->bosses), $want), fn ($n) => !isset($this->employees[$n])));
			$want = array_merge($want, array_slice(array_map('strval', $also), 0, 100));
		}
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
			$rows = $this->ahead[$level . '|' . implode(',', $chunk)] ?? HrisApi::all('employees', self::underQuery($level, $chunk));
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
			$this->askAhead($front);
			$next = array_diff(array_merge($this->loadUnder(1, $front), $this->loadUnder(2, $front)), $team, [$nik]);
			$team = array_merge($team, $next);
			$front = array_values($next);
		}

		return array_values($team);
	}

	/** "level|superiors" => rows asked by askAhead(), used by loadUnder() right after */
	private array $ahead = [];

	private static function underQuery(int $level, array $bosses): array
	{
		return ['status' => 'all', 'superior_' . $level => implode(',', $bosses)];
	}

	/** the two lists loadTeam() needs of one level (superior 1 and superior 2), at the same time */
	private function askAhead(array $bosses): void
	{
		$calls = [];
		foreach ([1, 2] as $level) {
			$want = array_values(array_filter(array_unique(array_map('strval', $bosses)), fn ($b) => !isset($this->superiors[$level . '|' . $b])));
			if ($want && count($want) <= 200) {
				$calls[$level . '|' . implode(',', $want)] = ['employees', self::underQuery($level, $want)];
			}
		}
		$this->ahead = count($calls) > 1 ? HrisApi::allTogether($calls) : [];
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
		if (!isset($this->ctx['relations'], $this->ctx['marital'])) {
			$lists = HrisApi::masters(['family-relations', 'marital-statuses']);
		}
		$this->ctx['relations'] ??= (function () use (&$lists) {
			$out = [];
			foreach ($lists['family-relations'] ?? [] as $r) {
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
			$lists['marital-statuses'] ?? [], fn () => []), 'kode', 'nama'), CASE_LOWER)) + ['single' => 'MS001', 'married' => 'MS004', 'widowed' => 'MS002'];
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

	/** asked together: the org masters of an employee; the city and type of a location */
	private const GROUPS = [['mst_posisi', 'mst_department', 'mst_lokasi', 'mst_tingkat_jabatan', 'mst_perusahaan'], ['mst_kota', 'mst_tipe_lokasi']];

	/** codes a call may name (longer = the whole list) */
	private const MAX_CODES = 150;

	/** master table => code => true: the codes the loaded employees (and their locations) point at */
	private array $refs = [];

	/** the masters $tables of one query: by code where the query (or the employees it asks) tells the codes, else whole, in one call each */
	private function masters(array $tables, ?array $hint, bool $ofEmployees): void
	{
		$ask = $whole = [];
		foreach ($tables as $table) {
			if ($hint && $hint['table'] === $table && $hint['column'] === 'kode' && in_array($table, self::BY_CODE, true) && count($hint['values']) <= self::MAX_CODES) {
				$ask[$table] = $hint['values'];
			} elseif ($ofEmployees && in_array($table, self::GROUPS[0], true) && count($this->refs[$table] ?? []) <= self::MAX_CODES) {
				$ask[$table] = [];
			} else {
				$whole[] = $table;
			}
		}
		// a lookup of one master of a group asks the others of the loaded employees too: the next queries need them
		$left = fn (string $t, array $codes) => array_values(array_filter(array_unique(array_map('strval', $codes)), fn ($c) => $c !== '' && !isset($this->codes[$t][strtoupper($c)])));
		$ask = array_map(fn ($t) => $left($t, array_merge($ask[$t], $ofEmployees ? array_keys($this->refs[$t] ?? []) : [])), array_combine(array_keys($ask), array_keys($ask)));
		$ask = array_filter($ask);
		foreach (self::GROUPS as $group) {
			if (array_intersect($group, array_keys($ask))) {
				foreach ($group as $t) {
					$more = isset($this->whole[$t]) ? [] : $left($t, array_keys($this->refs[$t] ?? []));
					if ($more && count($more) <= self::MAX_CODES) {
						$ask[$t] = array_values(array_unique(array_merge($ask[$t] ?? [], $more)));
					}
				}
			}
		}
		if ($ask) {
			$this->byCode($ask);
		}
		if ($whole) {
			$lists = HrisApi::masters(array_merge(array_map(fn ($t) => HrisRows::MASTERS[$t], $whole), in_array('mst_grup_bisnis', $whole, true) ? ['business-units'] : []));
			foreach ($whole as $table) {
				$this->put([$table => HrisRows::master($table, $lists[HrisRows::MASTERS[$table]] ?? [], fn () => $lists['business-units'] ?? [])], true);
				$this->whole[$table] = true;
			}
		}
	}

	/** only these records: master table => codes */
	private function byCode(array $ask): void
	{
		$codes = array_values(array_unique(array_merge(...array_values($ask))));
		$names = array_map(fn ($t) => HrisRows::MASTERS[$t], array_keys($ask));
		$plain = !array_filter($codes, fn ($c) => str_contains($c, ','));
		$got = [];
		foreach ($plain ? array_chunk($codes, self::MAX_CODES) : [] as $chunk) {
			foreach (HrisApi::masters($names, $chunk) as $name => $rows) {
				$got[$name] = array_merge($got[$name] ?? [], $rows);
			}
		}
		foreach ($ask as $table => $list) {
			$rows = $plain ? ($got[HrisRows::MASTERS[$table]] ?? []) : HrisApi::masterRecords(HrisRows::MASTERS[$table], $list);
			$mine = array_flip(array_map('strtoupper', $list));
			$rows = HrisRows::master($table, array_values(array_filter($rows, fn ($r) => isset($mine[strtoupper((string) $r['code'])]))), fn () => []);
			$this->put([$table => $rows], true);
			foreach ($list as $c) {
				$this->codes[$table][strtoupper($c)] = true;
			}
		}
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

	/** columns that point at a master, of the rows that come with an employee or a location */
	private const REFS = [
		'trn_posisi' => ['kode_posisi' => 'mst_posisi'], 'trn_department' => ['kode_department' => 'mst_department', 'kode_lokasi' => 'mst_lokasi'],
		'trn_detail_perusahaan' => ['kode_perusahaan' => 'mst_perusahaan', 'kode_lokasi' => 'mst_lokasi'],
		'trn_riwayat_tingkat_jabatan' => ['kode_tingkat_jabatan' => 'mst_tingkat_jabatan'],
		'mst_lokasi' => ['kode_kota' => 'mst_kota', 'kode_tipe_lokasi' => 'mst_tipe_lokasi'],
	];

	/** insert rows (table => rows); $replace: a newer row of the same key wins, else the first one stays */
	private function put(array $tables, bool $replace): void
	{
		$now = now('Asia/Jakarta')->format('Y-m-d H:i:s');
		foreach ($tables as $table => $rows) {
			$this->make($table);
			if ($rows === []) {
				continue;
			}
			if ($table === 'mst_biodata') {
				foreach ($rows as $r) {
					foreach (['nik_superior_01', 'nik_superior_02'] as $col) {
						if (($r[$col] ?? '') !== '') {
							$this->bosses[strtoupper((string) $r[$col])] = true;
						}
					}
				}
			}
			foreach (self::REFS[$table] ?? [] as $col => $master) {
				foreach ($rows as $r) {
					if (($r[$col] ?? '') !== '') {
						$this->refs[$master][(string) $r[$col]] = true;
					}
				}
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
