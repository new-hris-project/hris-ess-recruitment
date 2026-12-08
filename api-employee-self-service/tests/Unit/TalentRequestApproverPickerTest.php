<?php

namespace Tests\Unit;

use App\Services\TalentRequestApproverPicker;
use Tests\TestCase;

class TalentRequestApproverPickerTest extends TestCase
{
    private function node(int $id, string $grup, array $holders): array
    {
        return ['id' => $id, 'grup' => $grup, 'holders' => $holders];
    }

    private function niks(array $approvers): array
    {
        return array_column($approvers, 'nik');
    }

    public function test_requester_e_with_two_levels_takes_the_two_nearest_g_or_higher(): void
    {
        $chain = [$this->node(1, 'F', ['F1']), $this->node(2, 'G', ['G1']), $this->node(3, 'H', ['H1']), $this->node(4, 'H', ['H2'])];

        $this->assertSame(['G1', 'H1'], $this->niks(TalentRequestApproverPicker::pick('E', $chain, 2, 2)));
    }

    public function test_one_level_makes_f_eligible(): void
    {
        $chain = [$this->node(1, 'F', ['F1']), $this->node(2, 'G', ['G1'])];

        $this->assertSame(['F1', 'G1'], $this->niks(TalentRequestApproverPicker::pick('E', $chain, 2, 1)));
    }

    public function test_e_f_h_chain_falls_to_h_when_two_levels_are_needed(): void
    {
        $chain = [$this->node(1, 'F', ['F1']), $this->node(2, 'H', ['H1'])];

        $this->assertSame(['H1'], $this->niks(TalentRequestApproverPicker::pick('E', $chain, 2, 2)));
    }

    public function test_fewer_eligible_people_than_required_returns_those_there_are(): void
    {
        $chain = [$this->node(1, 'G', ['G1'])];

        $this->assertSame(['G1'], $this->niks(TalentRequestApproverPicker::pick('E', $chain, 3, 2)));
    }

    public function test_nobody_eligible_returns_empty(): void
    {
        $chain = [$this->node(1, 'F', ['F1'])];

        $this->assertSame([], TalentRequestApproverPicker::pick('E', $chain, 2, 2));
        $this->assertSame([], TalentRequestApproverPicker::pick('E', [], 2, 2));
    }

    public function test_group_i_is_never_an_approver(): void
    {
        $chain = [$this->node(1, 'I', ['I1']), $this->node(2, 'H', ['H1'])];

        $this->assertSame(['H1'], $this->niks(TalentRequestApproverPicker::pick('E', $chain, 2, 2)));
    }

    public function test_requester_in_group_h_with_two_levels_has_no_approver_because_i_is_excluded(): void
    {
        $chain = [$this->node(1, 'I', ['I1'])];

        $this->assertSame([], TalentRequestApproverPicker::pick('H', $chain, 2, 2));
    }

    public function test_nodes_nobody_holds_are_skipped(): void
    {
        $chain = [$this->node(1, 'G', []), $this->node(2, 'H', ['H1'])];

        $this->assertSame([['nik' => 'H1', 'id_so_detail' => 2]], TalentRequestApproverPicker::pick('E', $chain, 2, 2));
    }

    public function test_several_holders_of_one_node_count_as_separate_people_and_stop_at_the_count(): void
    {
        $chain = [$this->node(1, 'G', ['G1', 'G2', 'G3']), $this->node(2, 'H', ['H1'])];

        $this->assertSame(['G1', 'G2'], $this->niks(TalentRequestApproverPicker::pick('E', $chain, 2, 2)));
    }

    public function test_a_nik_holding_two_nodes_is_listed_once_at_the_nearest(): void
    {
        $chain = [$this->node(1, 'G', ['G1']), $this->node(2, 'H', ['G1', 'H1'])];

        $this->assertSame([['nik' => 'G1', 'id_so_detail' => 1], ['nik' => 'H1', 'id_so_detail' => 2]], TalentRequestApproverPicker::pick('E', $chain, 2, 2));
    }

    public function test_group_at_least_compares_letters_and_refuses_unknowns(): void
    {
        $this->assertTrue(TalentRequestApproverPicker::groupAtLeast('E', 'E'));
        $this->assertTrue(TalentRequestApproverPicker::groupAtLeast('g', 'E'));
        $this->assertFalse(TalentRequestApproverPicker::groupAtLeast('D', 'E'));
        $this->assertFalse(TalentRequestApproverPicker::groupAtLeast(null, 'E'));
        $this->assertFalse(TalentRequestApproverPicker::groupAtLeast('', 'E'));
        $this->assertFalse(TalentRequestApproverPicker::groupAtLeast('E', null));
    }

    public function test_unknown_requester_group_returns_empty(): void
    {
        $chain = [$this->node(1, 'H', ['H1'])];

        $this->assertSame([], TalentRequestApproverPicker::pick('', $chain, 2, 2));
        $this->assertNull(TalentRequestApproverPicker::targetGroup('', 2));
    }
}
