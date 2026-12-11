<?php

namespace App\Http\Controllers;

use App\Support\HrisMasters;
use App\Models\MstRecruitmentSlaModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The PTK lead time per location (mst_recruitment_sla), read by the dashboard's SLA Achievement. Rows are the hr_master locations:
 * they are not added or deleted by hand, only their lead time is changed. Spec 2026-11-06-recruitment-dashboard-design.md.
 */
class RecruitmentSlaController extends BaseController
{
	/** GET /recruitment-sla?search=&per_page= — every location, with its name; a location new in hr_master gets its row first. */
	public function index(Request $request): mixed
	{
		$this->addNewLocations();
		// full-api: the location names from the HRIS API v1
		$lokasi = HrisMasters::rows('mst_lokasi');
		$search = trim((string) $request->query('search'));
		$byName = $search === '' ? [] : $lokasi->filter(fn($l) => str_contains(mb_strtolower((string) $l->nama), mb_strtolower($search)))->keys()->all();
		$query = DB::table((new MstRecruitmentSlaModel)->getTable() . ' as s')
			->when($search !== '', fn($q) => $q->where(fn($q) => $q
				->where('s.lokasi', 'like', "%$search%")
				->orWhereIn('s.lokasi', $byName)))
			->orderBy('s.lokasi')
			->select(['s.id', 's.lokasi', 's.lead_time_ptk', 's.updated_at']);
		$page = $query->paginate($this->perPage($request));
		$page->getCollection()->transform(fn($r) => (object) ['id' => $r->id, 'lokasi' => $r->lokasi, 'nama_lokasi' => $lokasi[$r->lokasi]->nama ?? null,
			'lead_time_ptk' => $r->lead_time_ptk, 'updated_at' => $r->updated_at]);

		return $this->jsonPaginated($page);
	}

	/** PUT/PATCH /recruitment-sla/{id} {lead_time_ptk: 1..365} */
	public function update(Request $request, MstRecruitmentSlaModel $recruitmentSla): mixed
	{
		$validator = validator($request->all(), ['lead_time_ptk' => ['required', 'integer', 'min:1', 'max:365']]);
		if ($validator->fails()) {
			return $this->jsonFalse(['message' => 'Recruitment SLA validation failed.', 'data' => $validator->errors()->getMessages()], 400);
		}

		$recruitmentSla->update(['lead_time_ptk' => (int) $request->input('lead_time_ptk'), 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $recruitmentSla->refresh(), 'message' => 'Recruitment SLA updated successfully.']);
	}

	private function addNewLocations(): void
	{
		$table = (new MstRecruitmentSlaModel)->getTable();
		$have = DB::table($table)->pluck('lokasi')->flip();
		$missing = HrisMasters::rows('mst_lokasi')->keys()->reject(fn($kode) => $have->has($kode))->values();
		if ($missing->isEmpty()) return;

		$now = now(resolve('app_timezone'));
		DB::table($table)->insertOrIgnore($missing->map(fn($kode) => [
			'lokasi' => $kode, 'lead_time_ptk' => MstRecruitmentSlaModel::defaultFor($kode), 'created_at' => $now, 'updated_at' => $now,
		])->all());
	}
}
