<?php

namespace Tests\Unit;

use App\Services\TalentRequestApproverPicker;
use Tests\TestCase;

/** Who approves a PTK (the user, 17-12-2026): one person per level from Minimum Approver Group up, above the requester, never I or J. */
class TalentRequestApproverPickerTest extends TestCase
{
    private function node(int $id, string $grup, array $holders): array
    {
        return ['id' => $id, 'grup' => $grup, 'holders' => $holders];
    }

    /** E1 < F1 < G1 < H1 < I1 < J1, from the node above [from]. */
    private function chain(string $from): array
    {
        $all = array_map(fn ($g, $i) => $this->node($i + 1, $g, [$g . '1']), range('E', 'J'), array_keys(range('E', 'J')));

        return array_values(array_filter($all, fn ($n) => $n['grup'] > $from));
    }

    private function niks(array $approvers): array
    {
        return array_column($approvers, 'nik');
    }

    public function test_g_and_h_approve_whoever_below_them_requests(): void
    {
        $this->assertSame(['G1', 'H1'], $this->niks(TalentRequestApproverPicker::pick('E', $this->chain('E'), 2, 'G')));
        $this->assertSame(['G1', 'H1'], $this->niks(TalentRequestApproverPicker::pick('F', $this->chain('F'), 2, 'G')));
        $this->assertSame(['G1'], $this->niks(TalentRequestApproverPicker::pick('E', $this->chain('E'), 1, 'G')));
    }

    public function test_an_approver_is_above_the_requester(): void
    {
        $this->assertSame(['H1'], $this->niks(TalentRequestApproverPicker::pick('G', $this->chain('G'), 2, 'G')));
        // another G above a G requester does not approve
        $this->assertSame(['H1'], $this->niks(TalentRequestApproverPicker::pick('G', [$this->node(1, 'G', ['G2']), $this->node(2, 'H', ['H1'])], 2, 'G')));
    }

    public function test_i_and_j_never_approve_so_nobody_is_left_above_h(): void
    {
        $this->assertSame([], TalentRequestApproverPicker::pick('H', $this->chain('H'), 2, 'G'));
        $this->assertSame([], TalentRequestApproverPicker::pick('G', [$this->node(1, 'J', ['J1'])], 2, 'G'));
    }

    public function test_one_person_per_level(): void
    {
        $chain = [$this->node(1, 'G', ['G1', 'G2']), $this->node(2, 'G', ['G3']), $this->node(3, 'H', ['H1'])];
        $this->assertSame(['G1', 'H1'], $this->niks(TalentRequestApproverPicker::pick('E', $chain, 2, 'G')));
        $this->assertSame(['G1'], $this->niks(TalentRequestApproverPicker::pick('E', array_slice($chain, 0, 2), 2, 'G')));
    }

    public function test_a_vacant_position_is_skipped(): void
    {
        $chain = [$this->node(1, 'G', []), $this->node(2, 'H', ['H1'])];
        $this->assertSame([['nik' => 'H1', 'id_so_detail' => 2]], TalentRequestApproverPicker::pick('E', $chain, 2, 'G'));
        $this->assertSame([], TalentRequestApproverPicker::pick('E', [$this->node(1, 'G', []), $this->node(2, 'H', [])], 2, 'G'));
    }

    public function test_the_setting_decides_the_lowest_approver(): void
    {
        $this->assertSame(['F1', 'G1', 'H1'], $this->niks(TalentRequestApproverPicker::pick('E', $this->chain('E'), 5, 'F')));
        $this->assertSame(['H1'], $this->niks(TalentRequestApproverPicker::pick('E', $this->chain('E'), 2, 'H')));
    }

    public function test_a_nik_holding_two_nodes_is_listed_once_at_the_nearest(): void
    {
        $chain = [$this->node(1, 'G', ['G1']), $this->node(2, 'H', ['G1', 'H1'])];
        $this->assertSame([['nik' => 'G1', 'id_so_detail' => 1], ['nik' => 'H1', 'id_so_detail' => 2]], TalentRequestApproverPicker::pick('E', $chain, 2, 'G'));
    }

    public function test_a_requester_without_a_level_is_approved_from_the_setting_up_never_by_nobody(): void
    {
        $this->assertSame(['G1', 'H1'], $this->niks(TalentRequestApproverPicker::pick('', $this->chain('E'), 2, 'G')));
    }

    public function test_who_may_request_or_approve(): void
    {
        foreach (['E' => true, 'g' => true, 'H' => true, 'D' => false, 'I' => false, 'J' => false, '' => false] as $group => $ok) {
            $this->assertSame($ok, TalentRequestApproverPicker::allowed((string) $group, 'E'), "$group");
        }
        $this->assertFalse(TalentRequestApproverPicker::allowed(null, 'E'));
        $this->assertFalse(TalentRequestApproverPicker::allowed('E', null));
    }

    public function test_a_requester_is_above_the_position(): void
    {
        $this->assertTrue(TalentRequestApproverPicker::above('F', 'E'));
        $this->assertFalse(TalentRequestApproverPicker::above('E', 'E'));
        $this->assertFalse(TalentRequestApproverPicker::above('E', 'F'));
        $this->assertTrue(TalentRequestApproverPicker::above('E', ''));
        $this->assertFalse(TalentRequestApproverPicker::above('', 'C'));
    }
}
