<?php

namespace App\Support;

use App\Services\TalentRequestApproverPicker;

/**
 * The PTK rule of a company: PTK Rule of HRIS (Recruitment > Configuration), read from the HRIS API v1 (masters ptk-rules) when a
 * PTK is made. [approvers] people must approve a PTK; [lowest requester group] is the lowest grade group (A-J) that may request one;
 * [lowest approver group] is the lowest grade group that approves one, whoever the requester is (the user, 17-12-2026; it replaced
 * "levels above requester", which HRIS still keeps but nobody reads).
 * A company without an active rule uses the defaults. A PTK keeps the number of approvals it was made with (jumlah_approver; 0 = nobody
 * eligible above it, approved at once).
 * The same class lives in api-portal-recruitment: change both together.
 */
class TalentRequestRule
{
	public const DEFAULT_APPROVERS = 2;
	public const DEFAULT_REQUESTER_GROUP = 'E';
	public const DEFAULT_APPROVER_GROUP = 'G';

	/** @var array<string, array> the rules read in this request: company => attributes */
	private static array $read = [];

	/**
	 * @return array{0: int, 1: string, 2: string} approvers, lowest requester group, lowest approver group
	 * @throws \RuntimeException when HRIS cannot answer (no PTK is made with a guessed rule)
	 */
	public static function forCompany(?string $kode_perusahaan): array
	{
		$kode = trim((string) $kode_perusahaan);
		self::read([$kode]);
		$rule = self::$read[$kode] ?? [];

		return [
			self::number($rule['approvers_needed'] ?? null, self::DEFAULT_APPROVERS),
			self::group($rule['lowest_requester_group'] ?? null, self::DEFAULT_REQUESTER_GROUP),
			self::group($rule['lowest_approver_group'] ?? null, self::DEFAULT_APPROVER_GROUP),
		];
	}

	/** Reads the rules of several companies with one call (kept within the request only). */
	public static function read(array $companies): void
	{
		$new = array_values(array_unique(array_filter(array_map(fn($c) => trim((string) $c), $companies), fn($c) => $c !== '' && !isset(self::$read[$c]))));
		if (!$new) return;
		$rows = HrisApi::get('masters-bundle', ['names' => 'ptk-rules', 'codes' => implode(',', $new)])['data']['ptk-rules'] ?? [];
		self::$read += array_fill_keys($new, []);
		foreach ($rows as $row) {
			$kode = (string) $row['code'];
			if (in_array($kode, $new, true) && ($row['active'] ?? true)) self::$read[$kode] = $row['attributes'] ?? [];
		}
	}

	/** tests */
	public static function forget(): void
	{
		self::$read = [];
	}

	/** An empty or impossible number (the rule asks for at least one approver) gives the default. */
	private static function number(mixed $value, int $default): int
	{
		return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
	}

	/** The PTK letter of a job level group; a group that is not in the master (the old MGR = E) gives the default. */
	private static function group(mixed $group, string $default): string
	{
		$letter = TalentRequestApproverPicker::letter(preg_replace('/^GROUP /', '', strtoupper(trim((string) $group))));

		return preg_match('/^[A-J]$/', $letter) ? $letter : $default;
	}
}
