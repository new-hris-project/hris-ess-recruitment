<?php

namespace App\Support;

/**
 * The PTK rule of a company: PTK Rule of HRIS (Recruitment > Configuration), read from the HRIS API v1 (masters ptk-rules) when a
 * PTK is made. [approvers] people must approve a PTK; [levels above] is how many grade-group letters above the requester a person
 * must be to count as an approver; [lowest requester group] is the lowest grade group (A-J) that may request a PTK (only
 * api-employee-self-service uses it).
 * A company without an active rule uses the defaults. A PTK keeps the number of approvals it was made with (jumlah_approver).
 * The same class lives in api-employee-self-service: change both together.
 */
class TalentRequestRule
{
	public const DEFAULT_APPROVERS = 2;
	public const DEFAULT_LEVELS_ABOVE = 2;
	public const DEFAULT_REQUESTER_GROUP = 'E';

	/**
	 * @return array{0: int, 1: int, 2: string} approvers, levels above, lowest requester group
	 * @throws \RuntimeException when HRIS cannot answer (no PTK is made with a guessed rule)
	 */
	public static function forCompany(?string $kode_perusahaan): array
	{
		$kode = trim((string) $kode_perusahaan);
		$rows = $kode === '' ? [] : (HrisApi::get('masters-bundle', ['names' => 'ptk-rules', 'codes' => $kode])['data']['ptk-rules'] ?? []);
		$rule = [];
		foreach ($rows as $row) {
			if ((string) $row['code'] === $kode && ($row['active'] ?? true)) $rule = $row['attributes'] ?? [];
		}

		return [
			self::number($rule['approvers_needed'] ?? null, self::DEFAULT_APPROVERS),
			self::number($rule['levels_above_requester'] ?? null, self::DEFAULT_LEVELS_ABOVE),
			self::group($rule['lowest_requester_group'] ?? null),
		];
	}

	/** An empty or impossible number (a PTK needs at least one approver, one level above) gives the default. */
	private static function number(mixed $value, int $default): int
	{
		return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
	}

	/** The PTK letter of a job level group; a group that is not in the master (the old MGR = E) gives the default. */
	private static function group(mixed $group): string
	{
		$letter = TalentRequestApproverPicker::letter(preg_replace('/^GROUP /', '', strtoupper(trim((string) $group))));

		return preg_match('/^[A-J]$/', $letter) ? $letter : self::DEFAULT_REQUESTER_GROUP;
	}
}
