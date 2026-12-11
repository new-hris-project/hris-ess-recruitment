<?php

namespace App\Http\Controllers;

use App\Support\HrisMasters;
use Illuminate\Http\Request;

/** Work locations (hr_master.mst_lokasi), read-only: the master is managed elsewhere. */
class LokasiController extends BaseController
{
	/** GET /lokasi/dropdown?search= — active locations with their group and type names, not paginated. */
	public function dropdown(Request $request)
	{
		// full-api: from the HRIS API v1 (same fields; LIKE was case-insensitive)
		$s = mb_strtolower(trim((string) $request->query('search', '')));
		$groups = HrisMasters::rows('mst_lokasi_grup');
		$types = HrisMasters::rows('mst_tipe_lokasi');
		$rows = HrisMasters::rows('mst_lokasi')->filter(fn($l) => (int) $l->aktif === 1)
			->map(fn($l) => (object) ['kode' => $l->kode, 'nama' => $l->nama, 'kode_lokasi_grup' => $l->kode_lokasi_grup ?? null,
				'nama_lokasi_grup' => $groups[$l->kode_lokasi_grup ?? '']->nama ?? null, 'kode_tipe_lokasi' => $l->kode_tipe_lokasi ?? null,
				'nama_tipe_lokasi' => $types[$l->kode_tipe_lokasi ?? '']->nama ?? null, 'kota' => $l->kode_kota ?? null])
			->filter(fn($l) => $s === '' || str_contains(mb_strtolower((string) $l->kode), $s) || str_contains(mb_strtolower((string) $l->nama), $s) || str_contains(mb_strtolower((string) $l->nama_lokasi_grup), $s))
			->sort(fn($x, $y) => strcmp(mb_strtolower((string) $x->nama), mb_strtolower((string) $y->nama)) ?: strcmp($x->kode, $y->kode))
			->values();

		return $this->jsonTrue(['data' => $rows->map(fn($row) => (array) $row)]);
	}
}
