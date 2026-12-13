<?php

namespace App\Http\Controllers\Hris;

use App\Http\Controllers\BaseController;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasPassengerModel;
use Illuminate\Http\Request;

/**
 * full-api (13-12-2026): the business trips HRIS needs to know about (the Termination check "a record after the effective date
 * blocks the termination"). HRIS does not read the ESS databases: it asks here, server to server (X-Service-Key,
 * HrisOnBehalf:service, no X-Nik). Plain JSON (jsonTrue does not encrypt for HRIS).
 */
class HrisTripController extends BaseController
{
	/**
	 * POST hris/trip_rows {nik: [], after: Y-m-d}: the trips (trn_dinas_new) on which one of the employees travels (the requester
	 * travelling, or an employee passenger not canceled) whose last day is after `after`. The last day = the actual return date,
	 * else the end date, else the start date. Canceled and rejected trips are not listed. Earliest first:
	 * [{id, nik, start_date, end_date, last_day, status}], status = Pending Superior | Pending OM | Approved | Finished.
	 */
	public function rows(Request $request)
	{
		$v = $request->validate([
			'nik' => 'required|array|max:20000', 'nik.*' => 'string|max:30',
			'after' => 'required|date_format:Y-m-d',
		]);
		$niks = array_values(array_unique(array_map('strval', $v['nik'])));
		$passengers = (new TrnDinasPassengerModel())->getTable();
		$last = 'COALESCE(actual_return_date, end_date, start_date)';

		$trips = TrnDinasNewModel::query()
			->whereNull('canceled_at')->whereNull('rejected_at')
			->whereRaw("$last > ?", [$v['after']])
			->where(function ($q) use ($niks, $passengers) {
				$q->where(fn ($q) => $q->whereIn('nik', $niks)->where('employee_travels', 1))
					->orWhereIn('id', fn ($s) => $s->from($passengers)->select('id_dinas')->where('passenger_type', 'employee')
						->whereNull('canceled_at')->whereIn('nik', $niks));
			})
			->orderByRaw("start_date, id")
			->get();

		// the traveller of each trip among the asked employees (the requester, else the first employee passenger asked for)
		$riders = TrnDinasPassengerModel::query()->whereIn('id_dinas', $trips->pluck('id'))->where('passenger_type', 'employee')
			->whereNull('canceled_at')->whereIn('nik', $niks)->orderBy('id')->get(['id_dinas', 'nik'])->groupBy('id_dinas');

		$this->jsonTrue(['data' => $trips->map(fn ($t) => [
			'id' => (string) $t->id,
			'nik' => in_array((string) $t->nik, $niks, true) && (int) $t->employee_travels === 1
				? (string) $t->nik : (string) ($riders[$t->id][0]->nik ?? $t->nik),
			'start_date' => substr((string) $t->start_date, 0, 10),
			'end_date' => $t->end_date ? substr((string) $t->end_date, 0, 10) : null,
			'last_day' => substr((string) ($t->actual_return_date ?: ($t->end_date ?: $t->start_date)), 0, 10),
			'status' => $t->status,
		])->values()->all()]);
	}
}
