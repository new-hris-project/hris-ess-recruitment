<?php

namespace App\Support;


/**
 * full-api: the payroll masters and the C&B proposal settings from the HRIS API v1 (GET masters/{name}, scope masters.payroll)
 * instead of the payroll_2026 tables. Each row is an array: the record's attributes plus kode (the record key), nama (its name,
 * unless the attributes have one) and aktif (bool). Asked once per request (full-api, option 2: no cache).
 * @throws \RuntimeException when HRIS cannot answer
 */
class HrisPayroll
{
	private const CNB = ['salary-items', 'cnb-salary-items', 'salary-templates', 'cnb-company-templates', 'cnb-bpjs-employment-map',
		'cnb-bpjs-health-map', 'cnb-bpjs-formulas', 'bpjs-employment', 'bpjs-health'];

	/** @var array<string, array<string, array>> within one request */
	private static array $memo = [];

	/** @return array<string, array> code => row, in code order */
	public static function rows(string $name): array
	{
		if (isset(self::$memo[$name])) return self::$memo[$name];
		// full-api, option 2: asked from HRIS on every request, kept only within the request. The masters a C&B proposal needs
		// together come in one call (17-12-2026); an HRIS without masters-bundle is asked one by one, as before
		if (in_array($name, self::CNB, true)) {
			$names = array_values(array_filter(self::CNB, fn(string $n) => !isset(self::$memo[$n])));
			$got = HrisApi::together(['m' => ['masters-bundle', ['names' => implode(',', $names)]]])['m'];
			foreach ($got['data'] ?? [] as $n => $list) self::$memo[$n] = self::keyed($list);
			if (isset(self::$memo[$name])) return self::$memo[$name];
		}

		return self::$memo[$name] = self::keyed(HrisApi::all('masters/' . $name));
	}

	private static function keyed(array $list): array
	{
		$rows = [];
		foreach ($list as $r) {
			$a = (array) ($r['attributes'] ?? []);
			$rows[(string) $r['code']] = $a + ['kode' => (string) $r['code'], 'nama' => $r['name'] ?? null, 'aktif' => (bool) ($r['active'] ?? false)];
		}

		return $rows;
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
