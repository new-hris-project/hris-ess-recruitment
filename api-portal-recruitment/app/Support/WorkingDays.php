<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Working days for the recruitment lead time: the days of the location's shift (ESS mst_shift + mst_shift_detail, a day with a
 * start time, through EssApi), Monday to Friday when the location has no shift, never a holiday (HRIS holidays master).
 */
class WorkingDays
{
	private const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

	/** @var array<string, string[]> working day names per location */
	private static array $days = [];

	/** @var array<string, true>|null */
	private static ?array $holidays = null;

	/** Working days after $from up to and including $to (the same day is 0). */
	public static function between(string $from, string $to, ?string $lokasi): int
	{
		$days = self::daysOf($lokasi);
		$holidays = self::holidays();
		$count = 0;
		for ($d = CarbonImmutable::parse($from)->addDay(), $end = CarbonImmutable::parse($to); $d <= $end; $d = $d->addDay()) {
			if (in_array($d->englishDayOfWeek, $days, true) && !isset($holidays[$d->toDateString()])) $count++;
		}

		return $count;
	}

	/** @return string[] */
	private static function daysOf(?string $lokasi): array
	{
		$key = (string) $lokasi;
		if (isset(self::$days[$key])) return self::$days[$key];

		// full-api: the location's shift days from ESS (GET portal/shift_days), never the ESS database
		$days = $lokasi ? (EssApi::get('shift_days', ['lokasi' => $lokasi])['hari'] ?? []) : [];

		return self::$days[$key] = $days ?: self::WEEKDAYS;
	}

	/** @return array<string, true> */
	private static function holidays(): array
	{
		// full-api: the HRIS holidays master (API v1 holidays, tanggal)
		return self::$holidays ??= HrisMasters::rows('trn_hari_libur')->filter(fn($r) => (int) $r->aktif === 1)
			->mapWithKeys(fn($r) => [substr((string) ($r->tanggal ?? ''), 0, 10) => true])->all();
	}
}
