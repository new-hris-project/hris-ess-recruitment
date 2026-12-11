<?php

namespace App\Support;

/**
 * Keep in sync: api-portal-recruitment and api-employee-self-service (app/Support/SlotLevelFit.php).
 *
 * A PTK's slot must leave at least one job level for the C&B: a level of the slot's job level group
 * (mst_struktur_organisasi_detail.kode_group_tingkat_jabatan, e.g. C) that is also inside the range of the slot's position
 * (mst_posisi kode_tingkat_jabatan_awal..akhir, the range HRIS New Employee checks at Pass Onboarding). The user (10-12-2026)
 * chose to refuse the PTK when they do not meet, so the master data is fixed before there is a candidate.
 *
 * full-api (12-12-2026): in the portal the slot comes from the HRIS API v1 (HrisOrg) and the job levels and positions from its
 * masters (HrisMasters); the rule is the same as the api-employee-self-service copy.
 */
class SlotLevelFit
{
	/** Null when the slot fits (or has no rule to check), else the reason to refuse the PTK. */
	public static function problem(?int $slotId): ?string
	{
		if (!$slotId) return null;
		$s = HrisOrg::slot($slotId);
		if (!$s) return null;
		$kodePosisi = $s['position_id'] !== null ? $s['position_code'] : null;
		$posisi = $kodePosisi ? HrisMasters::find('mst_posisi', $kodePosisi) : null;
		$slot = (object) ['grup' => $s['job_level_group_code'], 'kode_posisi' => $kodePosisi, 'posisi' => $posisi?->nama,
			'awal' => $posisi?->kode_tingkat_jabatan_awal, 'akhir' => $posisi?->kode_tingkat_jabatan_akhir];

		$levels = HrisMasters::rows('mst_tingkat_jabatan')->filter(fn($l) => (int) $l->aktif === 1)
			->map(fn($l) => (object) ['kode' => $l->kode, 'kode_grup_tingkat_jabatan' => $l->kode_grup_tingkat_jabatan])->values();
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
