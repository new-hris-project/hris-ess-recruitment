<?php

namespace App\Http\Controllers;

use App\Support\HrisPeople;

use Illuminate\Http\Request;

/** Employees (HRIS API v1; was hr_master.mst_biodata), read-only: a picker for "who is the user / hiring manager". */
class KaryawanController extends BaseController
{
	/**
	 * GET /karyawan/dropdown?search=&limit= — employees who have not resigned (or resign after today), by name. The
	 * list is capped (limit default 100, at most 500) because it grows with the company; search to narrow it.
	 */
	public function dropdown(Request $request)
	{
		$today = now(resolve('app_timezone'))->toDateString();
		$limit = min(max((int) $request->query('limit', 100), 1), 500);

		// full-api: the active employees of the HRIS API v1, filtered and sorted here as the SQL did (LIKE is case-insensitive)
		$search = mb_strtolower(trim((string) $request->query('search', '')));
		$rows = collect(HrisPeople::active())
			->filter(fn($r) => HrisPeople::employed($r, $today))
			->filter(fn($r) => $search === '' || str_contains(mb_strtolower($r->nik), $search) || str_contains(mb_strtolower($r->nama), $search))
			->sortBy([['nama', 'asc'], ['nik', 'asc']])
			->take($limit)
			->map(fn($r) => (object) ['nik' => $r->nik, 'nama' => $r->nama, 'email_kantor' => $r->email_kantor])
			->values();

		return $this->jsonTrue(['data' => $rows->map(fn($row) => (array) $row)]);
	}
}
