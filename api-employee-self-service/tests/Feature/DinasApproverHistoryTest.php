<?php

namespace Tests\Feature;

use App\Http\Controllers\GeneralController;
use App\Models\TrnDinasNewModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Tests\Support\DinasDatabaseTestCase;

// In-memory: which trips the approval list and history of GeneralController read for one superior.
class DinasApproverHistoryTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // TRIP-1 was approved by B_SUP and then moved to A_SUP by a re-approval; TRIP-2 is B_SUP's open trip.
        foreach ([['TRIP-1', 'A_SUP'], ['TRIP-2', 'B_SUP'], ['TRIP-3', 'OTHER']] as [$id, $approver]) {
            (new TrnDinasNewModel())->forceFill(['id' => $id, 'nik' => 'TRAVELLER', 'created_by' => 'EMP', 'approver_nik' => $approver, 'revision' => 1])->save();
        }
    }

    private function log(string $trip, string $step, string $by, int $auto = 0): void
    {
        DB::table('trn_dinas_new_approval')->insert(['id_dinas' => $trip, 'revision' => 1, 'step' => $step, 'action' => 'approved', 'is_auto' => $auto, 'created_by' => $by]);
    }

    private function ids(string $nik): array
    {
        return (new DinasApproverHistoryHarness())->mine(TrnDinasNewModel::query(), $nik)->orderBy('id')->pluck('id')->all();
    }

    public function test_the_stored_approver_sees_their_trips(): void
    {
        $this->assertSame(['TRIP-2'], $this->ids('B_SUP'));
    }

    public function test_the_first_approver_keeps_a_trip_after_a_reapproval_moved_it(): void
    {
        $this->log('TRIP-1', 'superior', 'B_SUP');

        $this->assertSame(['TRIP-1', 'TRIP-2'], $this->ids('B_SUP'));
    }

    public function test_an_om_decision_does_not_add_the_trip_to_an_om_users_history(): void
    {
        $this->log('TRIP-1', 'om', 'OM_USER');

        $this->assertSame([], $this->ids('OM_USER'));
    }

    public function test_an_automatic_golden_ticket_approval_does_not_add_the_trip_for_the_requester(): void
    {
        $this->log('TRIP-3', 'superior', 'EMP', 1);

        $this->assertSame([], $this->ids('EMP'));
    }

    public function test_a_stranger_sees_nothing(): void
    {
        $this->log('TRIP-1', 'superior', 'B_SUP');

        $this->assertSame([], $this->ids('STRANGER'));
    }
}

class DinasApproverHistoryHarness extends GeneralController
{
    public function mine(Builder $query, string $nik): Builder
    {
        return $this->dinas_request_mine($query, $nik);
    }
}
