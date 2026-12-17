<?php

namespace App\Http\Controllers\Hris;

use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * full-api (12-12-2026): the ESS data HRIS Time Management needs (Attendance Status, Work Schedule, Change Shift). HRIS no longer
 * reads the ESS databases itself (one owner per database): it asks here, server to server (X-Service-Key, HrisOnBehalf:service,
 * no X-Nik). Plain JSON (jsonTrue does not encrypt for HRIS). The rows are as the tables keep them.
 */
class HrisTimeController extends BaseController
{
	private function mst(): string
	{
		return resolve('db_prefix') . resolve('db_ess_mst');
	}

	private function trn(): string
	{
		return resolve('db_prefix') . resolve('db_ess_trn');
	}

	/**
	 * GET hris/time_masters: activities [{kode, nama, is_present}], shifts [{kode, nama, days: [{hari, waktu_masuk, waktu_keluar}]}],
	 * shift_assignments [{kode_shift, kode_lokasi}] (the shift of a physical location).
	 */
	public function masters()
	{
		$shifts = [];
		foreach (DB::table($this->mst() . 'mst_shift')->orderBy('kode')->get(['kode', 'nama']) as $s) {
			$shifts[(string) $s->kode] = ['kode' => (string) $s->kode, 'nama' => (string) $s->nama, 'days' => []];
		}
		foreach (DB::table($this->mst() . 'mst_shift_detail')->orderBy('id')->get(['kode_shift', 'hari', 'waktu_masuk', 'waktu_keluar']) as $d) {
			if (isset($shifts[(string) $d->kode_shift])) {
				$shifts[(string) $d->kode_shift]['days'][] = ['hari' => (string) $d->hari, 'waktu_masuk' => $d->waktu_masuk, 'waktu_keluar' => $d->waktu_keluar];
			}
		}

		$this->jsonTrue(['data' => [
			'activities' => DB::table($this->mst() . 'mst_activity')->orderBy('kode')->get(['kode', 'nama', 'is_present'])
				->map(fn($a) => ['kode' => (string) $a->kode, 'nama' => (string) $a->nama, 'is_present' => (int) $a->is_present === 1])->all(),
			'shifts' => array_values($shifts),
			'shift_assignments' => DB::table($this->mst() . 'mst_shift_assignment')->orderBy('id')->get(['kode_shift', 'kode_lokasi'])
				->map(fn($a) => ['kode_shift' => (string) $a->kode_shift, 'kode_lokasi' => (string) $a->kode_lokasi])->all(),
		]]);
	}

	/**
	 * POST hris/time_rows {nik: [], from, to, history?}: per employee their shifts (trn_shift, every row, latest start first) and
	 * their daily activities of from..to (trn_activity, in id order), and mass_leave: [{kode_perusahaan, kode_lokasi, tanggal, nama,
	 * exception: [nik]}]. history = also id, created_at, created_by of the shifts.
	 */
	public function rows(Request $request)
	{
		$v = $request->validate([
			'nik' => 'required|array|max:20000', 'nik.*' => 'string|max:30',
			'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from',
			'history' => 'nullable|boolean',
		]);
		$cols = ['nik', 'kode_shift', 'tanggal_awal', 'tanggal_akhir'];
		if (!empty($v['history'])) $cols = array_merge(['id'], $cols, ['created_at', 'created_by']);
		$date = fn($x) => $x ? substr((string) $x, 0, 10) : null;
		$shifts = $activities = [];
		foreach (array_chunk(array_values(array_unique($v['nik'])), 500) as $part) {
			foreach (DB::table($this->trn() . 'trn_shift')->whereIn('nik', $part)->orderByDesc('tanggal_awal')->orderByDesc('id')->get($cols) as $r) {
				$r->tanggal_awal = $date($r->tanggal_awal);
				$r->tanggal_akhir = $date($r->tanggal_akhir);
				$shifts[] = $r;
			}
			foreach (DB::table($this->trn() . 'trn_activity')->whereIn('nik', $part)->whereBetween('date', [$v['from'], $v['to']])->orderBy('id')
				->get(['nik', 'kode_activity', 'date', 'time_in', 'time_out']) as $r) {
				$r->date = $date($r->date);
				$activities[] = $r;
			}
		}

		// 17-12-2026: the Mass Leave holidays (potong_cuti = 0) of from..to per company + location with their exception employees, so
		// Attendance Report and Work Schedule of HRIS show Holiday as the mobile app does (they showed Absent). HRIS knows the
		// workplace of each employee and picks the rows.
		$massLeave = [];
		foreach (app(\App\Services\MassLeaveService::class)->load($v['from'], $v['to']) as $place => $entries) {
			[$company, $location] = explode('|', $place, 2);
			foreach ($entries as $e) {
				$massLeave[] = ['kode_perusahaan' => $company, 'kode_lokasi' => $location, 'tanggal' => $e['tanggal'], 'nama' => $e['nama'],
					'exception' => array_map('strval', array_keys($e['exception']))];
			}
		}

		$this->jsonTrue(['data' => ['shifts' => $shifts, 'activities' => $activities, 'mass_leave' => $massLeave]]);
	}

	/**
	 * POST hris/shift_change {nik, kode_shift, from, to?, by}: HRIS Work Schedule › Change Shift, one trn_shift row (no end = from then
	 * on; the latest start that covers a day wins). HRIS checks its own rules first (scope, resign date, payroll lock). An unknown
	 * shift is refused with code SHIFT_NOT_FOUND.
	 */
	public function shiftChange(Request $request)
	{
		$v = $request->validate([
			'nik' => 'required|string|max:10', 'kode_shift' => 'required|string|max:3',
			'from' => 'required|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'by' => 'required|string|max:10',
		]);
		if (!DB::table($this->mst() . 'mst_shift')->where('kode', $v['kode_shift'])->exists()) {
			$this->jsonFalse(['message' => 'This shift is not found in Shift Setting.', 'code' => 'SHIFT_NOT_FOUND'], 400);
		}
		$now = now(resolve('app_timezone'))->format('Y-m-d H:i:s');
		$id = DB::table($this->trn() . 'trn_shift')->insertGetId([
			'nik' => $v['nik'], 'kode_shift' => $v['kode_shift'], 'tanggal_awal' => $v['from'], 'tanggal_akhir' => $v['to'] ?? null,
			'created_at' => $now, 'updated_at' => $now, 'created_by' => $v['by'], 'updated_by' => $v['by'],
		]);

		$this->jsonTrue(['data' => ['id' => $id]]);
	}
}
