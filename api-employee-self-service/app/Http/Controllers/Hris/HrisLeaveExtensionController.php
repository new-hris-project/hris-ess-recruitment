<?php

namespace App\Http\Controllers\Hris;

use App\Http\Controllers\BaseController;
use App\Models\PlafonCutiModel;
use App\Models\TrnPlafonCutiExtensionModel;
use App\Services\LeaveExtensionService;
use Illuminate\Http\Request;

/**
 * Extend Annual Leave of HRIS (A5-52, 19-12-2026), server to server (X-Service-Key, HrisOnBehalf:service, no X-Nik). HRIS checks the
 * rights and the data scope and writes the audit log; `by` = the NIK of the HRIS user (null when it has none).
 */
class HrisLeaveExtensionController extends BaseController
{
	/** POST hris/leave_periods {year, nik: []}: the leave period of that year per employee: [{nik, date, exp_date}] */
	public function periods(Request $request)
	{
		$v = $request->validate(['year' => 'required|integer|between:2000,2200', 'nik' => 'required|array|max:20000', 'nik.*' => 'string|max:30']);
		$this->jsonTrue(['data' => PlafonCutiModel::whereIn('nik', $v['nik'])->whereYear('date', $v['year'])->orderBy('id')->get(['nik', 'date', 'exp_date'])
			->keyBy(fn($p) => (string)$p->nik)->map(fn($p) => ['nik' => (string)$p->nik, 'date' => substr((string)$p->date, 0, 10), 'exp_date' => substr((string)$p->exp_date, 0, 10)])->values()->all()]);
	}

	/** POST hris/leave_extensions {nik?: [] (null = all), id?, page?, limit?}: the extensions in force, newest first */
	public function index(Request $request)
	{
		$v = $request->validate(['nik' => 'nullable|array|max:20000', 'nik.*' => 'string|max:30', 'id' => 'nullable|integer', 'page' => 'nullable|integer|min:1', 'limit' => 'nullable|integer|between:1,100']);
		$p = TrnPlafonCutiExtensionModel::whereNull('deleted_at')->when(isset($v['nik']), fn($q) => $q->whereIn('nik', $v['nik']))
			->when(isset($v['id']), fn($q) => $q->where('id', $v['id']))->orderByDesc('id')->paginate((int)($v['limit'] ?? 25), ['*'], 'page', (int)($v['page'] ?? 1));
		$rows = collect($p->items());
		$start = PlafonCutiModel::whereIn('id', $rows->pluck('id_plafon')->all())->pluck('date', 'id');
		$latest = TrnPlafonCutiExtensionModel::whereNull('deleted_at')->whereIn('id_plafon', $rows->pluck('id_plafon')->all())->groupBy('id_plafon')->selectRaw('max(id) as id')->pluck('id')->map(fn($i) => (int)$i)->all();
		$d = fn($x) => $x === null ? null : substr((string)$x, 0, 10);
		$this->jsonTrue(['data' => $rows->map(fn($r) => ['id' => (int)$r->id, 'nik' => (string)$r->nik, 'period_from' => $d($start[$r->id_plafon] ?? null), 'old_exp_date' => $d($r->exp_date_lama),
			'until' => $d($r->exp_date_baru), 'description' => (string)$r->description, 'latest' => in_array((int)$r->id, $latest, true), 'created_at' => (string)$r->created_at, 'created_by' => $r->created_by,
			'updated_at' => (string)$r->updated_at, 'updated_by' => $r->updated_by])->all(), 'total' => $p->total(), 'total_page' => $p->lastPage(), 'current_page' => $p->currentPage()]);
	}

	/** POST hris/leave_extend {year, nik: [], until, description, by}: {extended: [{nik, id, from, until}], skipped: [{nik, reason}]} */
	public function extend(Request $request)
	{
		$v = $request->validate(['year' => 'required|integer|between:2000,2200', 'nik' => 'required|array|min:1|max:20000', 'nik.*' => 'string|max:10|distinct'] + self::RULES);
		$this->jsonTrue(['data' => app(LeaveExtensionService::class)->extend((int)$v['year'], array_values(array_map('strval', $v['nik'])), $v['until'], trim($v['description']), $v['by'] ?? null)]);
	}

	/** POST hris/leave_extension_change {id, until, description, by}; only the latest extension of a period */
	public function change(Request $request)
	{
		$v = $request->validate(['id' => 'required|integer'] + self::RULES);
		$this->answer(app(LeaveExtensionService::class)->change((int)$v['id'], $v['until'], trim($v['description']), $v['by'] ?? null));
	}

	/** POST hris/leave_extension_delete {id, by}: the expiry date goes back to the one before the extension */
	public function remove(Request $request)
	{
		$v = $request->validate(['id' => 'required|integer', 'by' => 'nullable|string|max:10']);
		$this->answer(app(LeaveExtensionService::class)->remove((int)$v['id'], $v['by'] ?? null));
	}

	private const RULES = ['until' => 'required|date_format:Y-m-d', 'description' => 'required|string|max:255', 'by' => 'nullable|string|max:10'];

	private function answer(?string $refusal): void
	{
		$refusal === null ? $this->jsonTrue(['data' => true]) : $this->jsonFalse($refusal, 422);
	}
}
