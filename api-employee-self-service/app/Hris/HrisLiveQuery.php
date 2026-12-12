<?php

namespace App\Hris;

use Illuminate\Database\Query\Builder;

/**
 * full-api, option 2: a query on an HRIS table tells HrisLive which employees it asks (NIK, id or superior), so only those
 * are asked from HRIS. Any other query makes HrisLive load the whole table for the request.
 */
class HrisLiveQuery extends Builder
{
	private const KEYS = ['nik', 'id', 'kode', 'nik_superior_01', 'nik_superior_02'];

	protected function runSelect()
	{
		$this->tellKeys();

		return parent::runSelect();
	}

	public function exists()
	{
		$this->tellKeys();

		return parent::exists();
	}

	public function cursor()
	{
		$this->tellKeys();

		return parent::cursor();
	}

	private function tellKeys(): void
	{
		[$table, $alias] = self::bare(is_string($this->from) ? $this->from : '');
		foreach ($this->wheres as $w) {
			if (($w['boolean'] ?? 'and') !== 'and' || !isset($w['column']) || !is_string($w['column'])) {
				continue;
			}
			$parts = explode('.', str_replace(['"', '`'], '', $w['column']));
			$column = strtolower(end($parts));
			$owner = count($parts) > 1 ? strtolower($parts[count($parts) - 2]) : $table;
			if (($owner !== $table && $owner !== $alias) || !in_array($column, self::KEYS, true)) {
				continue;
			}
			$values = match ($w['type']) {
				'Basic' => ($w['operator'] ?? '') === '=' && is_scalar($w['value'] ?? null) ? [$w['value']] : null,
				'In', 'InRaw' => array_values(array_filter((array) $w['values'], 'is_scalar')),
				default => null,
			};
			if ($values !== null) {
				app(HrisLive::class)->hint(['table' => $table, 'column' => $column, 'values' => array_map('strval', $values)]);
				return;
			}
		}
		app(HrisLive::class)->hint(null);
	}

	/** [table, alias] of "hrisv1.mst_biodata as b" */
	private static function bare(string $from): array
	{
		$words = preg_split('/\s+as\s+|\s+/i', strtolower(trim(str_replace(['"', '`'], '', $from))));
		$parts = explode('.', $words[0] ?? '');

		return [end($parts), $words[1] ?? null];
	}
}
