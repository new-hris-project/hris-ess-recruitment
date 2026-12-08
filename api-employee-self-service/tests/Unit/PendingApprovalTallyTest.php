<?php

namespace Tests\Unit;

use App\Services\PendingApprovalService;
use PHPUnit\Framework\TestCase;

/**
 * The grouping rule only (PendingApprovalService::tally): no database.
 */
class PendingApprovalTallyTest extends TestCase
{
    public function test_both_superiors_are_counted_for_the_same_request(): void
    {
        $requests = [['type' => 'cuti', 'id' => '1', 'nik' => 'E1']];
        $superiors = ['E1' => ['S1', 'S2']];

        $this->assertSame(['S1' => 1, 'S2' => 1], PendingApprovalService::tally($requests, $superiors, []));
    }

    public function test_the_same_nik_on_both_superior_fields_counts_once(): void
    {
        $requests = [['type' => 'cuti', 'id' => '1', 'nik' => 'E1']];
        $superiors = ['E1' => ['S1', 'S1']];

        $this->assertSame(['S1' => 1], PendingApprovalService::tally($requests, $superiors, []));
    }

    public function test_empty_superiors_and_a_requester_who_is_their_own_superior_are_skipped(): void
    {
        $requests = [['type' => 'izin', 'id' => '1', 'nik' => 'E1'], ['type' => 'izin', 'id' => '2', 'nik' => 'E2'], ['type' => 'izin', 'id' => '3', 'nik' => 'E3']];
        $superiors = ['E1' => ['', ''], 'E2' => ['E2', ''], 'E3' => ['S1', '']];

        $this->assertSame(['S1' => 1], PendingApprovalService::tally($requests, $superiors, []));
    }

    public function test_a_requester_with_no_biodata_row_is_ignored(): void
    {
        $requests = [['type' => 'cuti', 'id' => '1', 'nik' => 'GONE']];

        $this->assertSame([], PendingApprovalService::tally($requests, [], []));
    }

    public function test_different_types_with_the_same_id_are_different_requests(): void
    {
        $requests = [['type' => 'cuti', 'id' => '7', 'nik' => 'E1'], ['type' => 'izin', 'id' => '7', 'nik' => 'E1']];
        $superiors = ['E1' => ['S1', '']];

        $this->assertSame(['S1' => 2], PendingApprovalService::tally($requests, $superiors, []));
    }

    public function test_a_request_pending_in_two_stages_for_one_person_counts_once(): void
    {
        $requests = [['type' => 'cuti', 'id' => '1', 'nik' => 'E1']];
        $superiors = ['E1' => ['S1', '']];
        $direct = [['type' => 'cuti', 'id' => '1', 'approver' => 'S1']];

        $this->assertSame(['S1' => 1], PendingApprovalService::tally($requests, $superiors, $direct));
    }

    public function test_direct_approvers_are_counted_and_an_unset_approver_is_skipped(): void
    {
        $direct = [
            ['type' => 'cuti', 'id' => '1', 'approver' => 'F1'],
            ['type' => 'dinas_request', 'id' => 'D1', 'approver' => 'F1'],
            ['type' => 'dinas_cancellation', 'id' => '5', 'approver' => ''],
        ];

        $this->assertSame(['F1' => 2], PendingApprovalService::tally([], [], $direct));
    }

    public function test_result_is_sorted_by_nik(): void
    {
        $requests = [['type' => 'cuti', 'id' => '1', 'nik' => 'E1']];
        $superiors = ['E1' => ['S9', 'S1']];

        $this->assertSame(['S1', 'S9'], array_keys(PendingApprovalService::tally($requests, $superiors, [])));
    }
}
