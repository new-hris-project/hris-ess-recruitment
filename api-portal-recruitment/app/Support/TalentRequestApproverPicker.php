<?php

namespace App\Support;

/**
 * Picks who approves a PTK from the requester's manager chain. No database: the caller reads the chain and its holders.
 * The same logic as App\Services\TalentRequestApproverPicker in api-employee-self-service (which approves the PTKs): change both together.
 */
class TalentRequestApproverPicker
{
    /**
     * Grade-group code => PTK letter (A-J). HRIS 3200 sets it per JL Group (PTK Order) and the bridge writes it to
     * hr_master.mst_grup_tingkat_jabatan.urutan_ptk, so groups such as NS, STF, MGR, EXE get an order (the user, 06-12-2026).
     * A code that is already one letter keeps its letter. Read once; without the table or column there is no map.
     */
    public static ?array $ranks = null;

    public static function letter(?string $group): string
    {
        $g = strtoupper(trim((string)$group));
        if ($g === '') return '';
        if (self::$ranks === null) {
            self::$ranks = [];
            try {
                // full-api: the job level groups of the HRIS API v1 (job-level-groups). urutan_ptk is not typed any more: HRIS sends
                // ptk_order, 1 = the lowest group (by the lowest point of its job levels), which is the letter A, 2 = B, ...
                foreach (\App\Support\HrisMasters::rows('mst_grup_tingkat_jabatan') as $row) {
                    $letter = self::orderLetter($row->ptk_order ?? null);
                    if ($letter !== null) self::$ranks[strtoupper((string)$row->kode)] = $letter;
                }
            } catch (\Throwable) {
                self::$ranks = [];
            }
        }
        return self::$ranks[$g] ?? $g;
    }

    /** ptk_order of the HRIS API (1, 2, ...) as the letter the picker counts with (A, B, ...); null when none or out of A-Z. */
    public static function orderLetter($order): ?string
    {
        if ($order === null || $order === '' || !is_numeric($order)) return null;
        $n = (int) $order;

        return $n >= 1 && $n <= 26 ? chr(ord('A') + $n - 1) : null;
    }

	/** Grade-group letter of the lowest eligible node: [requester_group] moved up by [levels_above] letters. Null when unknown. */
	public static function targetGroup(string $requester_group, int $levels_above): ?string
	{
		$requester_group = self::letter($requester_group);
		if (strlen($requester_group) !== 1 || $requester_group < 'A' || $requester_group > 'Z') return null;

		return chr(ord($requester_group) + max(1, $levels_above));
	}

	/**
	 * @param string $requester_group grade group of the requester's node
	 * @param array<int, array{id: int, grup: string, holders: array<int, string>}> $chain nodes above the requester, nearest first;
	 *        holders are the NIKs holding the node today
	 * @param int $count how many people must approve
	 * @param int $levels_above how many group letters above the requester a node must be
	 * @return array<int, array{nik: string, id_so_detail: int}> nearest first, one entry per NIK, at most [count]; empty when
	 *         nobody is eligible (or the requester's group is unknown). Group I is never an approver; nodes nobody holds are skipped.
	 */
	public static function pick(string $requester_group, array $chain, int $count, int $levels_above): array
	{
		$target = self::targetGroup($requester_group, $levels_above);
		if ($target === null) return [];

		$approvers = [];
		foreach ($chain as $node) {
			$grup = self::letter($node['grup']);
			if ($grup === '' || $grup === 'I' || strcmp($grup, $target) < 0) continue;
			foreach ($node['holders'] as $nik) {
				$nik = (string) $nik;
				if (isset($approvers[$nik])) continue;
				$approvers[$nik] = ['nik' => $nik, 'id_so_detail' => (int) $node['id']];
				if (count($approvers) >= max(1, $count)) break 2;
			}
		}

		return array_values($approvers);
	}
}
