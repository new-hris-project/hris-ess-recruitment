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

	/** Job level groups that neither request nor approve a PTK: I (CEO, COO) and J (adviser) (the user, 17-12-2026). */
	public const EXCLUDED = ['I', 'J'];

	/** Whether someone of [group] may request or approve: the letter [min] or a later one, and not an excluded one. False when either is unknown. */
	public static function allowed(?string $group, ?string $min): bool
	{
		$group = self::letter($group);
		$min = self::letter($min);
		if (strlen($group) !== 1 || strlen($min) !== 1 || in_array($group, self::EXCLUDED, true)) return false;
		return strcmp($group, $min) >= 0;
	}

	/** Whether [group] is a higher level than [other]: a requester must be above the position of the PTK. An [other] without a level is below everyone. */
	public static function above(?string $group, ?string $other): bool
	{
		$group = self::letter($group);
		$other = self::letter($other);
		if (strlen($group) !== 1) return false;
		return $other === '' || strcmp($group, $other) > 0;
	}

	/**
	 * @param string $requester_group grade group of the requester's node (HRIS Add PTK has no requester: the group of the PTK's own node)
	 * @param array<int, array{id: int, grup: string, holders: array<int, string>}> $chain nodes above the requester, nearest first;
	 *        holders are the NIKs holding the node today, without the requester
	 * @param int $count how many people must approve
	 * @param string $min_approver the lowest group that approves (Minimum Approver Group of PTK Rule)
	 * @return array<int, array{nik: string, id_so_detail: int}> nearest first, one person per grade group (G, then H), at most [count].
	 *         Everyone is [min_approver] or higher, above the requester and not in EXCLUDED; nodes nobody holds are skipped. Fewer when
	 *         fewer exist; empty when nobody is eligible: the PTK is then approved at once.
	 */
	public static function pick(string $requester_group, array $chain, int $count, string $min_approver): array
	{
		$approvers = [];
		$groups = [];
		foreach ($chain as $node) {
			$grup = self::letter($node['grup']);
			if (isset($groups[$grup]) || !self::allowed($grup, $min_approver) || !self::above($grup, $requester_group)) continue;
			foreach ($node['holders'] as $nik) {
				$nik = (string)$nik;
				if (isset($approvers[$nik])) continue;
				$approvers[$nik] = ['nik' => $nik, 'id_so_detail' => (int)$node['id']];
				$groups[$grup] = true;
				break;
			}
			if (count($approvers) >= max(1, $count)) break;
		}
		return array_values($approvers);
	}
}
