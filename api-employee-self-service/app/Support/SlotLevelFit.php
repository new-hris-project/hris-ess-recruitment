<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Keep in sync: api-portal-recruitment and api-employee-self-service (app/Support/SlotLevelFit.php).
 *
 * A PTK's slot must leave at least one job level for the C&B: a level of the slot's job level group
 * (mst_struktur_organisasi_detail.kode_group_tingkat_jabatan, e.g. C) that is also inside the range of the slot's position
 * (mst_posisi kode_tingkat_jabatan_awal..akhir, the range HRIS New Employee checks at Pass Onboarding). The user (10-12-2026)
 * chose to refuse the PTK when they do not meet, so the master data is fixed before there is a candidate.
 */
class SlotLevelFit
{
	/** Null when the slot fits (or has no rule to check), else the reason to refuse the PTK. */
	public static function problem(?int $slotId): ?string
	{
		if (!$slotId) return null;
		$prefix = resolve('db_prefix');
		$mst = $prefix . resolve('db_hr_master');
		$trn = $prefix . resolve('db_hr_transaksi');
		$slot = DB::connection(\App\Hris\HrisLive::DB)->table($mst . 'mst_struktur_organisasi_detail as d')
			->leftJoin($trn . 'trn_posisi as p', 'p.id', '=', 'd.id_trn_posisi')
			->leftJoin($mst . 'mst_posisi as mp', 'mp.kode', '=', 'p.kode_posisi')
			->where('d.id', $slotId)
			->first(['d.kode_group_tingkat_jabatan as grup', 'p.kode_posisi', 'mp.nama as posisi', 'mp.kode_tingkat_jabatan_awal as awal', 'mp.kode_tingkat_jabatan_akhir as akhir']);
		if (!$slot) return null;

		$levels = DB::connection(\App\Hris\HrisLive::DB)->table($mst . 'mst_tingkat_jabatan')->where('aktif', 1)->get(['kode', 'kode_grup_tingkat_jabatan']);
		$grup = trim((string) $slot->grup);
		$allowed = $grup !== '' ? $levels->where('kode_grup_tingkat_jabatan', $grup)->pluck('kode')->all() : null;
		if ($allowed === []) {
			return "Job level group $grup of this slot has no active job level. Ask HRIS to fix the master data before requesting a PTK.";
		}

		$first = trim((string) $slot->awal);
		if ($first !== '') {
			$codes = $levels->pluck('kode')->all();
			usort($codes, 'strnatcasecmp');
			$a = array_search($first, $codes, true);
			$z = array_search(trim((string) $slot->akhir) ?: $first, $codes, true);
			if ($a !== false && $z !== false) {
				$range = array_slice($codes, min($a, $z), abs($z - $a) + 1);
				if ($allowed !== null && !array_intersect($allowed, $range)) {
					$name = $slot->posisi ?: $slot->kode_posisi;
					return "The job level group of this slot ($grup) does not match position $name (job level "
						. $range[0] . '–' . end($range) . '). Ask HRIS to fix the organization structure or the position before requesting a PTK.';
				}
			}
		}

		return null;
	}
}
