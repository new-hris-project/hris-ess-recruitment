<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * full-api: the organization structure from the HRIS API v1 (GET org/slots?history=1, scope org.read) instead of
 * hr_master.mst_struktur_organisasi_detail + hr_transaksi.trn_struktur_organisasi / trn_posisi. Every slot, also the ones that
 * ended, with its holders (start_date, end_date). Kept 60 seconds and once per request.
 * @throws \RuntimeException when HRIS cannot answer
 */
class HrisOrg
{
	private const TTL = 60;

	/** @var array<int, array>|null */
	private static ?array $memo = null;

	/** @return array<int, array> so_detail_id => slot (the API record) */
	public static function slots(): array
	{
		if (self::$memo !== null) return self::$memo;
		$rows = Cache::get('hris-api:org:slots');
		if ($rows === null) {
			$rows = [];
			foreach (HrisApi::get('org/slots', ['history' => 1])['data'] ?? [] as $s) $rows[(int) $s['so_detail_id']] = $s;
			ksort($rows);
			Cache::put('hris-api:org:slots', $rows, self::TTL);
		}

		return self::$memo = $rows;
	}

	public static function slot(?int $id): ?array
	{
		return $id ? (self::slots()[$id] ?? null) : null;
	}

	/** Not ended on $day: no end date, or the end date on or after it (the old filter of the slots). */
	public static function open(array $slot, ?string $day = null): bool
	{
		$day ??= self::today();

		return $slot['end_date'] === null || $slot['end_date'] >= $day;
	}

	/**
	 * The holdings valid today as [{slot, nik}] by slot then NIK: started, and no end date or ending after today (the old rule of
	 * trn_struktur_organisasi: start_date <= today, end_date null or > today).
	 *
	 * @return array<int, array{slot: int, nik: string}>
	 */
	public static function holdings(): array
	{
		$today = self::today();
		$out = [];
		foreach (self::slots() as $id => $s) {
			foreach ($s['holders'] ?? [] as $h) {
				$from = $h['start_date'] ?? null;
				$to = $h['end_date'] ?? null;
				if ($from !== null && $from <= $today && ($to === null || $to > $today)) $out[] = ['slot' => $id, 'nik' => (string) $h['employee_no']];
			}
		}
		usort($out, fn($a, $b) => [$a['slot'], $a['nik']] <=> [$b['slot'], $b['nik']]);

		return $out;
	}

	/** The name of the job title of a slot (mst_posisi.nama), null when it has none. */
	public static function titleName(?array $slot): ?string
	{
		// the old tables had the names trimmed
		$name = trim((string) ($slot['job_title_name'] ?? ''));

		return $name === '' ? null : $name;
	}

	private static function today(): string
	{
		return now(resolve('app_timezone'))->toDateString();
	}

	public static function forget(): void
	{
		self::$memo = null;
	}
}
