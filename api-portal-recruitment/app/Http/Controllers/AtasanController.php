<?php

namespace App\Http\Controllers;

use App\Support\HrisPeople;

use Illuminate\Http\Request;

/** The superiors of an employee (HRIS API v1; was hr_master.mst_biodata), the candidates for an approval. Read-only. */
class AtasanController extends BaseController
{
	/**
	 * GET /atasan/dropdown?nik= — superior 1 and 2 of the NIK (default: the logged-in one), by level. An empty
	 * superior and one who has resigned are left out; the level stays the superior's number.
	 */
	public function dropdown(Request $request)
	{
		$nik = (string) ($request->query('nik') ?: $this->nik($request));
		// full-api: superior 1 and 2 as HRIS gives them (API v1 superior_1 / superior_2; was mst_biodata.nik_superior_01/_02)
		$employee = HrisPeople::find($nik);
		if (!$employee) return $this->jsonFalse('Employee not found.', 404);

		$today = now(resolve('app_timezone'))->toDateString();
		$rows = [];
		$people = HrisPeople::many(array_filter([$employee->nik_superior_01, $employee->nik_superior_02]));
		foreach ([1 => $employee->nik_superior_01, 2 => $employee->nik_superior_02] as $level => $superior) {
			if (!$superior) continue;

			$person = $people[$superior] ?? null;
			if (!$person || ($person->tanggal_resign !== null && $person->tanggal_resign <= $today)) continue;

			$rows[] = ['level' => $level, 'nik' => $person->nik, 'nama' => $person->nama];
		}

		return $this->jsonTrue(['data' => $rows]);
	}
}
