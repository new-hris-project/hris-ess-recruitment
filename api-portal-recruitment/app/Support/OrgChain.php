<?php

namespace App\Support;

/**
 * The chain of slots above a person in the org structure. A slot (hr_master.mst_struktur_organisasi_detail) points to
 * its parent slot in id_so_detail; a person sits in a slot through hr_transaksi.trn_struktur_organisasi, where the same
 * column name id_so_detail means the slot the NIK is assigned to.
 *
 * full-api (12-12-2026): from the HRIS API v1 (HrisOrg, org/slots?history=1) instead of hr_master / hr_transaksi.
 */
class OrgChain
{
	/** Highest level a caller may ask for. */
	public const MAX_LEVEL = 5;

	/**
	 * The slots above $slot as [level => slot id], level 1 being its parent. Stops at the top of the tree, at a slot
	 * missing from $parentOf, or when the chain loops. $parentOf maps slot id => parent slot id (or null).
	 */
	public static function climb(array $parentOf, int $slot, int $levels): array
	{
		$chain = [];
		$seen = [$slot => true];
		for ($level = 1; $level <= $levels; $level++) {
			$parent = $parentOf[$slot] ?? null;
			if (!$parent || isset($seen[$parent])) break;

			$chain[$level] = $slot = (int) $parent;
			$seen[$slot] = true;
		}

		return $chain;
	}

	/** Every slot's parent: slot id => parent slot id (or null); every slot, also the ones that ended. */
	public static function parentMap(): array
	{
		return array_map(fn(array $s) => $s['parent_so_detail_id'], HrisOrg::slots());
	}

	/** The slots a NIK holds today. */
	public static function slotsOf(string $nik): array
	{
		return array_values(array_unique(array_column(array_filter(HrisOrg::holdings(), fn($h) => $h['nik'] === $nik), 'slot')));
	}

	/** Current holders of the given slots as [{slot, nik}], by NIK. */
	public static function holdersOf(array $slotIds): array
	{
		if (!$slotIds) return [];
		$want = array_flip(array_map('intval', $slotIds));
		$rows = array_values(array_filter(HrisOrg::holdings(), fn($h) => isset($want[$h['slot']])));
		usort($rows, fn($a, $b) => strcmp($a['nik'], $b['nik']));

		return $rows;
	}
}
