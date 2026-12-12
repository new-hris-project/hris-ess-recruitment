<?php

namespace App\Hris;

use Closure;
use Illuminate\Database\SQLiteConnection;
use RuntimeException;

/**
 * full-api, option 2: the connection "hrisv1" (in-memory SQLite of the request, see HrisLive). Before a query runs, the HRIS
 * tables it names are filled from the HRIS API v1. HRIS data is read-only here: inserts, updates and deletes are refused.
 */
class HrisLiveConnection extends SQLiteConnection
{
	public function __construct()
	{
		parent::__construct(fn () => app(HrisLive::class)->pdo(), ':memory:', '', ['driver' => 'sqlite', 'name' => HrisLive::DB,
			'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]);
	}

	/** DB::connection('hrisv1')->table(...) tells HrisLive its keys too */
	public function query()
	{
		return new HrisLiveQuery($this, $this->getQueryGrammar(), $this->getPostProcessor());
	}

	public function getPdo()
	{
		return app(HrisLive::class)->pdo();
	}

	public function getReadPdo()
	{
		return $this->getPdo();
	}

	protected function run($query, $bindings, Closure $callback)
	{
		app(HrisLive::class)->prepare((string) $query, $bindings);

		// the tables live in the main schema of the in-memory database
		$sql = preg_replace('/(["`]?)' . HrisLive::DB . '\\1\\./i', '', (string) $query);

		return parent::run(self::sqlite($sql), $bindings, $callback);
	}

	/** the MySQL date arithmetic of the old HRIS queries, in SQLite: DATE_SUB / DATE_ADD (x, INTERVAL n DAY) */
	private static function sqlite(string $sql): string
	{
		return preg_replace_callback('/\\bDATE_(SUB|ADD)\\(\\s*([^,()]+(?:\\([^()]*\\))?[^,()]*),\\s*INTERVAL\\s+(\\d+)\\s+DAY\\s*\\)/i',
			fn ($m) => 'DATE(' . trim($m[2]) . ", '" . (strtoupper($m[1]) === 'SUB' ? '-' : '+') . $m[3] . " day')", $sql);
	}

	public function insert($query, $bindings = [])
	{
		$this->readOnly();
	}

	public function update($query, $bindings = [])
	{
		$this->readOnly();
	}

	public function delete($query, $bindings = [])
	{
		$this->readOnly();
	}

	public function affectingStatement($query, $bindings = [])
	{
		$this->readOnly();
	}

	public function statement($query, $bindings = [])
	{
		$this->readOnly();
	}

	public function unprepared($query)
	{
		$this->readOnly();
	}

	private function readOnly(): never
	{
		throw new RuntimeException('HRIS data is read-only in api-ess: change it in HRIS.');
	}
}
