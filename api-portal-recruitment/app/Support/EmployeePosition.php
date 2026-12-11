<?php

namespace App\Support;

/**
 * The position an employee holds today.
 *
 * full-api (12-12-2026): the job title of the employee in HRIS (API v1 employees, job_title_name) instead of
 * hr_transaksi.trn_riwayat_posisi, which LegacySync filled from the same HRIS field.
 */
class EmployeePosition
{
	/** mst_posisi.nama of the position held today (not the alias of a structure node: the user, 10-12-2026); null when none. */
	public static function of(?string $nik): ?string
	{
		if ($nik === null || $nik === '') return null;
		$e = HrisPeople::find($nik);
		$name = $e && HrisPeople::employed($e) ? trim((string) ($e->api['job_title_name'] ?? '')) : '';

		return $name === '' ? null : $name;
	}

	/**
	 * @param list<string> $niks
	 * @return array<string, ?string>
	 */
	public static function ofMany(array $niks): array
	{
		$niks = array_values(array_unique(array_filter($niks)));
		HrisPeople::many($niks);
		$out = [];
		foreach ($niks as $nik) $out[$nik] = self::of($nik);

		return $out;
	}
}
