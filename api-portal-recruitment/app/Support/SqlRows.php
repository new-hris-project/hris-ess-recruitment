<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * full-api: rows read from the HRIS API v1 as a derived table of literals, for joinSub / leftJoinSub, so a query that joined the
 * old hr_master / hr_transaksi tables keeps its aliases, filters, search, order and paging in SQL without reading those databases
 * (no table is created). Values are quoted by the connection; the texts get the collation of the portal tables.
 */
class SqlRows
{
	private const COLLATION = 'utf8mb4_general_ci';

	/**
	 * @param list<string> $columns
	 * @param iterable<array|object> $rows each row read by column name (missing = NULL)
	 */
	public static function of(array $columns, iterable $rows): string
	{
		$pdo = DB::connection()->getPdo();
		$value = function ($v) use ($pdo): string {
			if ($v === null) return 'NULL';
			if (is_bool($v)) return $v ? '1' : '0';
			if (is_int($v) || is_float($v)) return (string) $v;

			return 'CONVERT(' . $pdo->quote((string) $v) . ' USING utf8mb4) COLLATE ' . self::COLLATION;
		};
		$selects = [];
		foreach ($rows as $row) {
			$row = (array) $row;
			$parts = [];
			foreach ($columns as $c) $parts[] = $value($row[$c] ?? null) . ' AS `' . $c . '`';
			$selects[] = 'SELECT ' . implode(', ', $parts);
		}
		if (!$selects) {
			// no row: the columns only, typed as text so a join still compares them
			return 'SELECT ' . implode(', ', array_map(fn($c) => "CAST(NULL AS CHAR) COLLATE " . self::COLLATION . " AS `$c`", $columns)) . ' FROM DUAL WHERE 1 = 0';
		}

		return implode(' UNION ALL ', $selects);
	}

	/** The rows of an HRIS master (HrisMasters, old table name) with the given old columns, optionally only $codes. */
	public static function master(string $table, array $columns, ?array $codes = null): string
	{
		$rows = HrisMasters::rows($table);
		if ($codes !== null) {
			$want = array_flip(array_filter(array_map('strval', $codes), fn($c) => $c !== ''));
			$rows = $rows->filter(fn($r) => isset($want[(string) $r->kode]));
		}

		return self::of($columns, $rows->values());
	}
}
