<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The title shown for an employee: the name of their position (mst_posisi) from the employee data. Same rule as
 * TeamController::get_employee_nik. Not the alias of a structure node: modules read the employee data and roles, the
 * structure only for PTK (the user, 10-12-2026).
 */
class PositionName
{
	/**
	 * @param array<int, string|int|null> $niks
	 * @return array<string, string> nik => title (a nik without a position is left out)
	 */
	public static function forNiks(array $niks): array
	{
		$niks = array_values(array_unique(array_filter(array_map('strval', $niks), fn($n) => $n !== '')));
		if (!$niks) return [];

		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$in = implode(',', array_fill(0, count($niks), '?'));

		// full-api, option 2: these employees asked from HRIS now, the query runs on them (app/Hris/HrisLive)
		$rows = app(\App\Hris\HrisLive::class)->within($niks, fn () => DB::connection(\App\Hris\HrisLive::DB)->select("SELECT bio.nik,
			mp.nama AS nama_jabatan
			FROM {$hr_mst}mst_biodata bio
			LEFT JOIN {$hr_trn}trn_riwayat_posisi rp ON rp.id = (
				SELECT x.id FROM {$hr_trn}trn_riwayat_posisi x
				WHERE x.nik = bio.nik
				AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir = '0000-00-00' OR x.tanggal_akhir >= NOW())
				ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1
			)
			LEFT JOIN {$hr_trn}trn_posisi tp ON tp.id = rp.id_posisi
			LEFT JOIN {$hr_mst}mst_posisi mp ON mp.kode = tp.kode_posisi
			WHERE bio.nik IN ($in)", $niks));

		$titles = [];
		foreach ($rows as $row) {
			if ($row->nama_jabatan !== null && $row->nama_jabatan !== '') $titles[(string)$row->nik] = $row->nama_jabatan;
		}
		return $titles;
	}
}
