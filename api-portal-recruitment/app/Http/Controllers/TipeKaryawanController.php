<?php

namespace App\Http\Controllers;

use App\Support\HrisMasters;
use Illuminate\Http\Request;

/**
 * The kinds of hire a PTK may have, from hr_master.mst_tipe_karyawan, read-only: the active ones HRIS marks is_ptk = 1. check_so
 * says whether a PTK of that kind takes a vacant slot of the org structure (1) or is outside the structure budget (0, filed in ESS).
 */
class TipeKaryawanController extends BaseController
{
	/** GET /tipe-karyawan/dropdown?search= — `bulan` is the usual length in months (0 = no end). */
	public function dropdown(Request $request)
	{
		// full-api: from the HRIS API v1
		$s = mb_strtolower(trim((string) $request->query('search', '')));
		$rows = HrisMasters::rows('mst_tipe_karyawan')->filter(fn($t) => (int) $t->is_ptk === 1 && (int) $t->aktif === 1)
			->filter(fn($t) => $s === '' || str_contains(mb_strtolower((string) $t->kode), $s) || str_contains(mb_strtolower((string) $t->nama), $s))
			->sort(fn($x, $y) => strcmp(mb_strtolower((string) $x->nama), mb_strtolower((string) $y->nama)))
			->values();

		return $this->jsonTrue(['data' => $rows->map(fn($row) => ['kode' => $row->kode, 'nama' => $row->nama, 'bulan' => (int) $row->bulan, 'check_so' => (bool) $row->check_so])->values()]);
	}
}
