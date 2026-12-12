<?php

namespace App\Http\Controllers\Hris;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * full-api (12-12-2026): what HRIS takes from ESS on its cut-off pull (hris:ess-pull): the leave, permits, attendance corrections
 * and medical claims that are final in ESS, and those of them that were canceled or rejected after HRIS took them.
 * HRIS used to read the ESS tables itself (EssLeavePull, EssPermitPull, EssAttendancePull, EssMedicalPull); now it asks here,
 * server to server (X-Service-Key, HrisOnBehalf:service, no X-Nik). The rules of "final" are the same as before. Nothing is written.
 */
class HrisPullController extends BaseController
{
	private const KINDS = ['leave', 'permit', 'attendance', 'medical'];

	private function mst(): string
	{
		return resolve('db_prefix') . resolve('db_ess_mst');
	}

	private function trn(): string
	{
		return resolve('db_prefix') . resolve('db_ess_trn');
	}

	private static function day($x): ?string
	{
		return $x ? substr((string) $x, 0, 10) : null;
	}

	/**
	 * POST hris/pull_final {kind, from, done: [ids already taken], limit}: the final ones, oldest id first.
	 * - leave: [{id, nik, reason, days: [{date, tipe}]}]
	 * - permit: [{id, nik, reason, days: [{date, kode_activity, start_time, end_time}]}] + activities {kode: {nama, is_cuti_tidak_dibayar, is_late}}
	 * - attendance: [{id, nik, date, time_in, time_out}]
	 * - medical: [{id, nik, kode_medical_type, tgl_dokumen, klaim_total, klaim_total_penyesuaian, approved_hrd_at}]
	 */
	public function final(Request $request)
	{
		$v = $request->validate([
			'kind' => 'required|in:' . implode(',', self::KINDS),
			'from' => 'required|date_format:Y-m-d',
			'done' => 'nullable|array|max:200000', 'done.*' => 'string|max:40',
			'limit' => 'nullable|integer|min:1|max:1000',
		]);
		$done = array_values(array_unique($v['done'] ?? []));
		$limit = (int) ($v['limit'] ?? 200);
		$t = $this->trn();
		$out = ['rows' => []];

		switch ($v['kind']) {
			case 'leave':
				$rows = DB::table($t . 'trn_cuti as c')
					->whereNotNull('c.approved_at')->whereNull('c.rejected_at')->whereNull('c.canceled_at')
					->where(fn($q) => $q->whereNotNull('c.approved_final_at')
						->orWhereNotExists(fn($d) => $d->from($t . 'trn_cuti_detail as d')->whereColumn('d.id_header', 'c.id')->where('d.tipe', 'potong_gaji')))
					->whereExists(fn($d) => $d->from($t . 'trn_cuti_detail as d')->whereColumn('d.id_header', 'c.id')->where('d.date', '>=', $v['from']))
					->when($done, fn($q) => $q->whereNotIn('c.id', $done))
					->orderBy('c.id')->limit($limit)->get(['c.id', 'c.nik', 'c.reason']);
				$days = $rows->isEmpty() ? collect() : DB::table($t . 'trn_cuti_detail')->whereIn('id_header', $rows->pluck('id')->all())
					->orderBy('date')->get(['id_header', 'date', 'tipe'])->groupBy('id_header');
				$out['rows'] = $rows->map(fn($r) => ['id' => (int) $r->id, 'nik' => (string) $r->nik, 'reason' => $r->reason,
					'days' => ($days[$r->id] ?? collect())->map(fn($d) => ['date' => self::day($d->date), 'tipe' => $d->tipe])->values()->all()])->all();
				break;

			case 'permit':
				$rows = DB::table($t . 'trn_izin as c')
					->whereNotNull('c.approved_at')->whereNull('c.rejected_at')->whereNull('c.canceled_at')
					->whereExists(fn($d) => $d->from($t . 'trn_izin_detail as d')->whereColumn('d.id_header', 'c.id')->where('d.date', '>=', $v['from']))
					->when($done, fn($q) => $q->whereNotIn('c.id', $done))
					->orderBy('c.id')->limit($limit)->get(['c.id', 'c.nik', 'c.reason']);
				$days = $rows->isEmpty() ? collect() : DB::table($t . 'trn_izin_detail')->whereIn('id_header', $rows->pluck('id')->all())
					->orderBy('date')->get(['id_header', 'date', 'kode_activity', 'start_time', 'end_time']);
				$out['rows'] = $rows->map(fn($r) => ['id' => (int) $r->id, 'nik' => (string) $r->nik, 'reason' => $r->reason,
					'days' => $days->where('id_header', $r->id)->map(fn($d) => ['date' => self::day($d->date), 'kode_activity' => $d->kode_activity,
						'start_time' => $d->start_time, 'end_time' => $d->end_time])->values()->all()])->all();
				$out['activities'] = (object) DB::table($this->mst() . 'mst_activity')->whereIn('kode', $days->pluck('kode_activity')->unique()->all())
					->get(['kode', 'nama', 'is_cuti_tidak_dibayar', 'is_late'])
					->mapWithKeys(fn($a) => [(string) $a->kode => ['nama' => (string) $a->nama,
						'is_cuti_tidak_dibayar' => (int) ($a->is_cuti_tidak_dibayar ?? 0), 'is_late' => (int) ($a->is_late ?? 0)]])->all();
				break;

			case 'attendance':
				$out['rows'] = DB::table($t . 'trn_attendance')->whereNotNull('approved_hrd_at')->whereNull('rejected_hrd_at')->whereNull('rejected_superior_at')
					->whereNull('canceled_at')->where('date', '>=', $v['from'])->when($done, fn($q) => $q->whereNotIn('id', $done))
					->orderBy('id')->limit($limit)->get(['id', 'nik', 'date', 'time_in', 'time_out'])
					->map(fn($r) => ['id' => (int) $r->id, 'nik' => (string) $r->nik, 'date' => self::day($r->date), 'time_in' => $r->time_in, 'time_out' => $r->time_out])->all();
				break;

			case 'medical':
				$out['rows'] = DB::table($t . 'trn_medical')->whereNotNull('approved_hrd_at')->whereNull('rejected_hrd_at')->whereNull('rejected_superior_at')
					->whereNull('canceled_at')->whereNull('cancel_approved_at')->where('pembayaran_muka', 'Employee')->where('approved_hrd_at', '>=', $v['from'])
					->when($done, fn($q) => $q->whereNotIn('id', $done))->orderBy('id')->limit($limit)
					->get(['id', 'nik', 'kode_medical_type', 'tgl_dokumen', 'klaim_total', 'klaim_total_penyesuaian', 'approved_hrd_at'])
					->map(fn($r) => ['id' => (string) $r->id, 'nik' => (string) $r->nik, 'kode_medical_type' => (string) $r->kode_medical_type,
						'tgl_dokumen' => self::day($r->tgl_dokumen), 'klaim_total' => $r->klaim_total, 'klaim_total_penyesuaian' => $r->klaim_total_penyesuaian,
						'approved_hrd_at' => $r->approved_hrd_at ? substr((string) $r->approved_hrd_at, 0, 19) : null])->all();
				break;
		}

		$this->jsonTrue(['data' => $out]);
	}

	/**
	 * POST hris/pull_gone {kind, ids: [ids HRIS took], limit}: those of them canceled or rejected in ESS since.
	 * [{id, nik, date}] (date only for attendance, the day to put back).
	 */
	public function gone(Request $request)
	{
		$v = $request->validate([
			'kind' => 'required|in:' . implode(',', self::KINDS),
			'ids' => 'required|array|max:200000', 'ids.*' => 'string|max:40',
			'limit' => 'nullable|integer|min:1|max:1000',
		]);
		$ids = array_values(array_unique($v['ids']));
		$limit = (int) ($v['limit'] ?? 200);
		$t = $this->trn();
		$q = match ($v['kind']) {
			'leave' => DB::table($t . 'trn_cuti')->where(fn($q) => $q->whereNotNull('canceled_at')->orWhereNotNull('rejected_at')),
			'permit' => DB::table($t . 'trn_izin')->where(fn($q) => $q->whereNotNull('canceled_at')->orWhereNotNull('rejected_at')),
			'attendance' => DB::table($t . 'trn_attendance')->where(fn($q) => $q->whereNotNull('canceled_at')->orWhereNotNull('rejected_hrd_at')),
			'medical' => DB::table($t . 'trn_medical')->where(fn($q) => $q->whereNotNull('canceled_at')->orWhereNotNull('cancel_approved_at')->orWhereNotNull('rejected_hrd_at')),
		};
		$cols = $v['kind'] === 'attendance' ? ['id', 'nik', 'date'] : ['id', 'nik'];
		$rows = $q->whereIn('id', $ids)->orderBy('id')->limit($limit)->get($cols)
			->map(fn($r) => ['id' => $v['kind'] === 'medical' ? (string) $r->id : (int) $r->id, 'nik' => (string) $r->nik,
				'date' => isset($r->date) ? self::day($r->date) : null])->all();

		$this->jsonTrue(['data' => ['rows' => $rows]]);
	}
}
