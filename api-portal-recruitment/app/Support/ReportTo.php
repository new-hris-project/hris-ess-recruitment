<?php

namespace App\Support;

/**
 * "Report To" on the offering letter (spec 2026-11-20-offering-letter-generate-design.md): from the PTK slot, go up the organisation
 * structure (mst_struktur_organisasi_detail.id_so_detail) to the first superior slot whose grade group is E or higher (A lowest …
 * J highest). The PTK slot itself is not counted, so a Manager E1 reports to the next E+ above.
 */
class ReportTo
{
	public const MIN_GROUP = 'E';

	private const MAX_HOPS = 20;

	/** {id, nama, nik} of the Report To slot of a PTK slot (nik = its first current holder, null when vacant), or null. */
	public static function slotFor(?int $ptkSlotId): ?array
	{
		if (!$ptkSlotId) return null;
		$found = self::firstAtOrAbove(self::chainAbove($ptkSlotId));
		if (!$found) return null;
		$holders = OfferingRoles::holdersOf($found['id']);

		return ['id' => $found['id'], 'nama' => $found['nama'], 'nik' => $holders[0] ?? null];
	}

	/**
	 * The first slot of [$chain] (superiors, nearest first; each ['id', 'grup', 'nama']) whose grade group is [$min] or higher, or null.
	 * A slot without a group is passed over.
	 */
	public static function firstAtOrAbove(array $chain, string $min = self::MIN_GROUP): ?array
	{
		foreach ($chain as $slot) {
			$grup = strtoupper(trim((string) ($slot['grup'] ?? '')));
			if ($grup !== '' && strcmp($grup, strtoupper($min)) >= 0) return $slot;
		}

		return null;
	}

	/** The superiors of a slot, nearest first, as ['id', 'grup', 'nama' (the position name; a slot alias is not shown, the user 10-12-2026)]. */
	private static function chainAbove(int $slotId): array
	{
		// full-api (12-12-2026): the structure from the HRIS API v1 (HrisOrg); the name is the slot's job title (old inner join: none = null)
		$read = function (int $id) {
			$s = HrisOrg::slot($id);

			return $s ? (object) ['id' => (int) $s['so_detail_id'], 'id_so_detail' => $s['parent_so_detail_id'],
				'kode_group_tingkat_jabatan' => $s['job_level_group_code'], 'nama' => $s['position_id'] !== null ? HrisOrg::titleName($s) : null] : null;
		};

		$chain = [];
		$seen = [$slotId => true];
		$parent = $read($slotId)?->id_so_detail;
		while ($parent && !isset($seen[$parent]) && count($chain) < self::MAX_HOPS) {
			$seen[$parent] = true;
			$row = $read((int) $parent);
			if (!$row) break;
			$chain[] = ['id' => (int) $row->id, 'grup' => $row->kode_group_tingkat_jabatan, 'nama' => $row->nama];
			$parent = $row->id_so_detail;
		}

		return $chain;
	}
}
