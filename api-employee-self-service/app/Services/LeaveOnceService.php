<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnActivityModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnIzinDetailModel;
use Carbon\Carbon;

/**
 * An activity with is_only_once = 1 (mst_activity, A5-48) is taken once during employment: a leave or permit of it on or after the
 * join date that is not rejected or canceled (pending ones count), or a day of it in trn_activity (approved, or entered by HR).
 */
class LeaveOnceService
{
	public function taken(string $nik, string $kode): bool
	{
		$join = BiodataModel::where('nik', $nik)->value('tanggal_bergabung');
		$since = filled($join) ? Carbon::parse($join)->format('Y-m-d') : null;
		$from = fn($q) => $q->when($since !== null, fn($w) => $w->where('date', '>=', $since));
		$active = fn($q) => $q->where('nik', $nik)->whereNull('rejected_at')->whereNull('canceled_at');

		return $from(TrnCutiDetailModel::where('kode_activity', $kode))->whereHas('cuti', $active)->exists()
			|| $from(TrnIzinDetailModel::where('kode_activity', $kode))->whereHas('izin', $active)->exists()
			|| $from(TrnActivityModel::where('kode_activity', $kode)->where('nik', $nik))->exists();
	}
}
