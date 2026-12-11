<?php

namespace App\Support;


/**
 * Who may draft (C&B/Payroll) and approve (VP HR) offering proposals, from the organisation structure: a NIK holds a
 * position when hr_transaksi.trn_struktur_organisasi has a row for it that has started and not ended (the same rule as
 * talentRequestApprovers in api-employee-self-service). Configured in config/recruitment.php.
 *
 * TODO: while a setting is empty its check is skipped and any HR login passes. Fill both in once HR confirms the ids.
 *
 * full-api (12-12-2026): the structure from the HRIS API v1 (HrisOrg) and the names from HrisPeople, no hr_master / hr_transaksi.
 */
class OfferingRoles
{
	/**
	 * A call of HRIS 3200: the roles are set in HRIS User Group, not by a slot of the structure (the user, 10-12-2026). C&B = the Edit
	 * button of C&B Proposal, VP HR = the Approve button of C&B Approval; HRIS sends the user's rights as keys (X-Hris-Keys).
	 */
	private static function viaHris(): bool
	{
		return request()->attributes->get('via_hris') === true;
	}

	private static function hrisHolds(string $key): bool
	{
		return in_array($key, (array) request()->attributes->get('hris_keys', []), true);
	}

	/** Current members of the C&B/Payroll department may draft, edit and submit versions and record the call. */
	public static function isCnb(?string $nik): bool
	{
		if (self::viaHris()) return $nik !== null && self::hrisHolds('recruitment_cnb_proposal.create');
		$soId = config('recruitment.cnb_so_id');
		if (!$soId) return true;

		return $nik !== null && self::holds($nik, fn(array $s) => (string) $s['so_id'] === (string) $soId);
	}

	/** The current VP HR may approve, revise or reject a version. */
	public static function isVpHr(?string $nik): bool
	{
		if (self::viaHris()) return $nik !== null && self::hrisHolds('recruitment_cnb_approval.approve');
		$soDetailId = self::vpHrSlot();
		if (!$soDetailId) return true;

		return $nik !== null && in_array($nik, self::holdersOf($soDetailId), true);
	}

	/**
	 * The slot of the VP HR (mst_struktur_organisasi_detail.id), looked up by its position (config recruitment.vp_hr_kode_posisi)
	 * among the slots that have not ended; null when the structure has none.
	 */
	public static function vpHrSlot(): ?int
	{
		$kode = config('recruitment.vp_hr_kode_posisi');
		if (!$kode) return null;
		foreach (HrisOrg::slots() as $id => $s) {
			// the slot's position (inner join of trn_posisi): a slot without one never matches
			if ($s['position_id'] !== null && (string) $s['position_code'] === (string) $kode && HrisOrg::open($s)) return (int) $id;
		}

		return null;
	}

	/** Only the current Talent Management Manager may post a vacancy to the web portal or edit a posted one. No holder = nobody. */
	public static function isTalentManagementManager(?string $nik): bool
	{
		// a call of HRIS 3200: who may post is set in HRIS (the button of its menu Job Vacancy in the User Group), HRIS has checked it
		if (request()->attributes->get('via_hris') === true) return $nik !== null;

		$slot = (int) config('recruitment.posting_so_detail_id');

		return $nik !== null && $slot && in_array($nik, self::holdersOf($slot), true);
	}

	/**
	 * Current holders of the recruitment tree (recruiter_root_so_detail_id and the slots below it) as [{nik, nama}], by name. $search
	 * matches the NIK or the name. Only these may be assigned to a PTK.
	 *
	 * @return array<int, array{nik: string, nama: ?string}>
	 */
	public static function recruiters(?string $search = null, int $limit = 50): array
	{
		$niks = array_values(array_unique(array_column(self::recruiterHoldings(), 'nik')));
		$names = HrisPeople::names($niks);
		$rows = [];
		foreach ($niks as $nik) {
			// the old inner join with mst_biodata: a holder HRIS does not know is left out
			if (!array_key_exists($nik, $names)) continue;
			$nama = $names[$nik];
			if ($search && mb_stripos($nik, $search) === false && mb_stripos((string) $nama, $search) === false) continue;
			$rows[] = ['nik' => $nik, 'nama' => $nama];
		}
		usort($rows, fn($a, $b) => [mb_strtolower((string) $a['nama']), $a['nik']] <=> [mb_strtolower((string) $b['nama']), $b['nik']]);

		return array_slice($rows, 0, $limit);
	}

	/** True when the NIK currently holds a slot of the recruitment tree. */
	public static function isRecruiter(string $nik): bool
	{
		// the recruiter of a PTK is a holder of the recruitment tree of the organisation structure, also through HRIS (the user,
		// 10-12-2026: the list of Assign Recruiter comes from the structure, as the old app)
		return in_array($nik, array_column(self::recruiterHoldings(), 'nik'), true);
	}

	/**
	 * Holdings of the recruitment tree: the slot recruiter_root_so_detail_id and every slot below it that has not ended. No setting
	 * matches nobody. @return array<int, array{slot: int, nik: string}>
	 */
	private static function recruiterHoldings(): array
	{
		$root = (int) config('recruitment.recruiter_root_so_detail_id');
		if (!$root) return [];
		$tree = array_flip(self::subtreeOf($root));
		$slots = HrisOrg::slots();

		return array_values(array_filter(HrisOrg::holdings(), fn($h) => isset($tree[$h['slot']]) && isset($slots[$h['slot']]) && HrisOrg::open($slots[$h['slot']])));
	}

	/** $root and the ids of all slots below it (children point to their parent in id_so_detail), safe against loops. */
	private static function subtreeOf(int $root): array
	{
		$children = [];
		foreach (OrgChain::parentMap() as $id => $parent) {
			if ($parent) $children[(int) $parent][] = (int) $id;
		}

		$found = [$root => true];
		$queue = [$root];
		while ($queue) {
			foreach ($children[array_shift($queue)] ?? [] as $child) {
				if (isset($found[$child])) continue;
				$found[$child] = true;
				$queue[] = $child;
			}
		}

		return array_keys($found);
	}

	/** NIKs currently holding the given position (mst_struktur_organisasi_detail.id), by NIK. */
	public static function holdersOf(int $soDetailId): array
	{
		return array_column(OrgChain::holdersOf([$soDetailId]), 'nik');
	}

	/** Name of the position of a slot of the organisation structure (mst_posisi; a slot alias is not shown), or null. */
	public static function positionNameOfSlot(?int $soDetailId): ?string
	{
		$s = HrisOrg::slot($soDetailId);

		return $s && $s['position_id'] !== null ? HrisOrg::titleName($s) : null;
	}

	/** Name of the position a NIK currently holds (the lowest slot id if several), or null. */
	public static function positionNameOfNik(string $nik): ?string
	{
		return self::positionNameOfSlot(OrgChain::slotsOf($nik)[0] ?? null);
	}

	/** Whether the NIK holds today a slot that $matches. */
	private static function holds(string $nik, callable $matches): bool
	{
		$slots = HrisOrg::slots();
		foreach (HrisOrg::holdings() as $h) {
			if ($h['nik'] === $nik && isset($slots[$h['slot']]) && $matches($slots[$h['slot']])) return true;
		}

		return false;
	}
}
