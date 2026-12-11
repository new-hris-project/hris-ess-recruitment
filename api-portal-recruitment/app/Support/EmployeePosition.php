<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** The position an employee holds today, from the job history (hr_transaksi.trn_riwayat_posisi). */
class EmployeePosition
{
	/** mst_posisi.nama of the position held today (not the alias of a structure node: the user, 10-12-2026); null when none. */
	public static function of(?string $nik): ?string
	{
		if ($nik === null || $nik === '') return null;

		$prefix = resolve('db_prefix');
		$hrMaster = $prefix . resolve('db_hr_master');
		$hrTrn = $prefix . resolve('db_hr_transaksi');
		$today = now(resolve('app_timezone'))->toDateString();

		return DB::table($hrTrn . 'trn_riwayat_posisi as r')
			->join($hrTrn . 'trn_posisi as p', 'p.id', '=', 'r.id_posisi')
			->join($hrMaster . 'mst_posisi as mp', 'mp.kode', '=', 'p.kode_posisi')
			->where('r.nik', $nik)
			->where('r.tanggal_awal', '<=', $today)
			->where(fn($q) => $q->whereNull('r.tanggal_akhir')->orWhere('r.tanggal_akhir', '0000-00-00')->orWhere('r.tanggal_akhir', '>=', $today))
			->orderByDesc('r.tanggal_awal')->orderByDesc('r.id')
			->value('mp.nama');
	}

	/**
	 * @param list<string> $niks
	 * @return array<string, ?string>
	 */
	public static function ofMany(array $niks): array
	{
		$out = [];
		foreach (array_unique(array_filter($niks)) as $nik) $out[$nik] = self::of($nik);

		return $out;
	}
}
