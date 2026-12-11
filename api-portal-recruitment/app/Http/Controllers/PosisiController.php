<?php

namespace App\Http\Controllers;

use App\Support\HrisMasters;
use Illuminate\Http\Request;

/** Positions (hr_master.mst_posisi), read-only: the master is managed elsewhere. */
class PosisiController extends BaseController
{
	/** GET /posisi/dropdown?search= — active positions with the names of their start and end level, not paginated. */
	public function dropdown(Request $request)
	{
		// full-api: from the HRIS API v1 (same fields; LIKE was case-insensitive)
		$s = mb_strtolower(trim((string) $request->query('search', '')));
		$levels = HrisMasters::rows('mst_tingkat_jabatan');
		$rows = HrisMasters::rows('mst_posisi')->filter(fn($p) => (int) $p->aktif === 1)
			->filter(fn($p) => $s === '' || str_contains(mb_strtolower((string) $p->kode), $s) || str_contains(mb_strtolower((string) $p->nama), $s))
			->sort(fn($x, $y) => strcmp(mb_strtolower((string) $x->nama), mb_strtolower((string) $y->nama)) ?: strcmp($x->kode, $y->kode))
			->map(fn($p) => (object) ['kode' => $p->kode, 'nama' => $p->nama,
				'kode_tingkat_jabatan_awal' => $p->kode_tingkat_jabatan_awal, 'nama_tingkat_jabatan_awal' => $levels[$p->kode_tingkat_jabatan_awal ?? '']->nama ?? null,
				'kode_tingkat_jabatan_akhir' => $p->kode_tingkat_jabatan_akhir, 'nama_tingkat_jabatan_akhir' => $levels[$p->kode_tingkat_jabatan_akhir ?? '']->nama ?? null])
			->values();

		return $this->jsonTrue(['data' => $rows->map(fn($row) => (array) $row)]);
	}
}
