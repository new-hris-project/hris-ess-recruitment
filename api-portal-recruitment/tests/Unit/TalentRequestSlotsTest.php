<?php

namespace Tests\Unit;

use App\Support\HrisOrg;
use App\Support\HrisPeople;
use App\Support\TalentRequestApproverPicker;
use App\Support\TalentRequestRule;
use App\Support\TalentRequestSlots;
use Tests\TestCase;

/** Which vacant positions HRIS may request (no superior can do it in MSS) and who approves them (17-12-2026). */
class TalentRequestSlotsTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		TalentRequestApproverPicker::$ranks = [];
	}

	protected function tearDown(): void
	{
		TalentRequestApproverPicker::$ranks = null;
		TalentRequestSlots::forget();
		TalentRequestRule::forget();
		$this->set(HrisPeople::class, 'memo', []);
		HrisOrg::forget();
		parent::tearDown();
	}

	private function set(string $class, string $name, mixed $value): void
	{
		(new \ReflectionProperty($class, $name))->setValue(null, $value);
	}

	/** Slots top-down: [id => [group, nik or null]]; every slot hangs under the one before it. */
	private function org(array $slots, array $off = []): void
	{
		$rows = $people = $holders = [];
		$parent = null;
		foreach ($slots as $id => [$group, $nik]) {
			$rows[$id] = ['so_detail_id' => $id, 'parent_so_detail_id' => $parent, 'job_level_group_code' => $group, 'budget' => 1, 'end_date' => null,
				'allow_request_ptk' => !in_array($id, $off, true), 'holders' => $nik ? [['employee_no' => $nik, 'start_date' => '2020-01-01', 'end_date' => null]] : []];
			if ($nik) {
				$holders[$id] = [$nik];
				$people[$nik] = (object) ['nik' => $nik, 'nama' => "Name $nik", 'tanggal_resign' => null, 'api' => ['company_code' => 'J05', 'job_level_group_code' => $group]];
			}
			$parent = $id;
		}
		$this->set(HrisOrg::class, 'memo', $rows);
		$this->set(HrisPeople::class, 'memo', $people);
		$this->set(TalentRequestSlots::class, 'holders', $holders);
		$this->set(TalentRequestRule::class, 'read', ['J05' => ['approvers_needed' => 2, 'lowest_requester_group' => 'E', 'lowest_approver_group' => 'G']]);
	}

	private function approvers(int $slot): array
	{
		return array_column(TalentRequestSlots::approvers($slot, 2, 'G'), 'nik');
	}

	public function test_a_position_with_a_superior_who_can_request_is_left_to_mss(): void
	{
		$this->org([1 => ['G', 'G1'], 2 => ['E', 'E1'], 3 => ['C', null]]);
		$this->assertSame('E1', TalentRequestSlots::requester(3));
	}

	public function test_a_g_position_is_requested_by_h_and_by_hris_without_one(): void
	{
		$this->org([1 => ['J', 'J1'], 2 => ['H', 'H1'], 3 => ['G', null]]);
		$this->assertSame('H1', TalentRequestSlots::requester(3));

		// I and J neither request nor approve; a vacant H seat counts as no H
		$this->org([1 => ['J', 'J1'], 2 => ['I', 'I1'], 3 => ['H', null], 4 => ['G', null]]);
		$this->assertNull(TalentRequestSlots::requester(4));
		$this->assertSame([], $this->approvers(4));
	}

	public function test_a_superior_below_the_lowest_requester_group_or_without_the_right_cannot_request(): void
	{
		$this->org([1 => ['D', 'D1'], 2 => ['C', null]]);
		$this->assertNull(TalentRequestSlots::requester(2));

		$this->org([1 => ['H', 'H1'], 2 => ['G', null]], [1]);
		$this->assertNull(TalentRequestSlots::requester(2));
		// the approval still runs when somebody eligible is above the position
		$this->assertSame(['H1'], $this->approvers(2));
	}

	public function test_one_person_per_level_approves_up_to_the_number_of_the_rule(): void
	{
		$this->org([1 => ['H', 'H2'], 2 => ['H', 'H1'], 3 => ['G', 'G2'], 4 => ['G', 'G1'], 5 => ['D', null]]);
		$this->assertSame(['G1', 'H1'], $this->approvers(5));
		$this->assertSame(['G1'], array_column(TalentRequestSlots::approvers(5, 1, 'G'), 'nik'));
	}
}
