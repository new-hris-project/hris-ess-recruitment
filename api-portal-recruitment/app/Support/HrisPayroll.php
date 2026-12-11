<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * full-api: the payroll masters and the C&B proposal settings from the HRIS API v1 (GET masters/{name}, scope masters.payroll)
 * instead of the payroll_2026 tables. Each row is an array: the record's attributes plus kode (the record key), nama (its name,
 * unless the attributes have one) and aktif (bool). Kept 5 minutes (Cache-Control max-age=300 of the API) and once per request.
 * @throws \RuntimeException when HRIS cannot answer
 */
class HrisPayroll
{
	/** @var array<string, array<string, array>> within one request */
	private static array $memo = [];

	/** @return array<string, array> code => row, in code order */
	public static function rows(string $name): array
	{
		if (isset(self::$memo[$name])) return self::$memo[$name];
		$rows = Cache::get('hris-api:payroll:' . $name);
		if ($rows === null) {
			$rows = [];
			foreach (HrisApi::all('masters/' . $name) as $r) {
				$a = (array) ($r['attributes'] ?? []);
				$rows[(string) $r['code']] = $a + ['kode' => (string) $r['code'], 'nama' => $r['name'] ?? null, 'aktif' => (bool) ($r['active'] ?? false)];
			}
			Cache::put('hris-api:payroll:' . $name, $rows, 300);
		}

		return self::$memo[$name] = $rows;
	}

	/** The active rows only. @return array<string, array> */
	public static function active(string $name): array
	{
		return array_filter(self::rows($name), fn(array $r) => $r['aktif']);
	}

	public static function find(string $name, ?string $code): ?array
	{
		return $code === null || $code === '' ? null : (self::rows($name)[$code] ?? null);
	}

	/** "Yes" / 1 / true => true (HRIS keeps a yes/no field as Yes / No). */
	public static function yes(mixed $v): bool
	{
		return $v === true || $v === 1 || $v === '1' || (is_string($v) && strcasecmp($v, 'Yes') === 0);
	}

	/** A period master (start_date, end_date empty = no end) that covers $date. */
	public static function validOn(array $row, string $date): bool
	{
		$from = (string) ($row['start_date'] ?? '');
		$to = (string) ($row['end_date'] ?? '');

		return ($from === '' || $from <= $date) && ($to === '' || $to >= $date);
	}

	public static function forget(): void
	{
		self::$memo = [];
	}
}
