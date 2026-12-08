<?php

namespace Tests\Feature;

use App\Models\TrnDinasNewModel;
use App\Services\DinasApprovalChangesService;
use Illuminate\Support\Facades\DB;
use Tests\Support\DinasDatabaseTestCase;

// In-memory: what the manager sees when a trip comes back for approval (Excel, 2026-11-10).
class DinasApprovalChangesTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->table('trn_dinas_change_log', ['id_dinas', 'item_type', 'item_id', 'action', 'changes', 'reason', 'reapproval', 'notification_pending', 'created_by']);
        // present() names the person who made each change.
        $this->table('mst_biodata', ['nik', 'nama']);
        $this->table('mst_transport_type', ['kode', 'nama']);
        DB::table('mst_transport_type')->insert(['kode' => 'AIRPLANE', 'nama' => 'Airplane']);
    }

    private function trip(int $revision, ?string $approved_at = null, string $id = 'TEST-TRIP'): TrnDinasNewModel
    {
        $trip = new TrnDinasNewModel();
        $trip->forceFill(['id' => $id, 'nik' => 'EMP', 'created_by' => 'EMP', 'revision' => $revision, 'approved_at' => $approved_at])->save();
        DB::table('trn_dinas_new_approval')->insert(['id_dinas' => $id, 'revision' => 1, 'step' => 'superior', 'action' => 'approved', 'is_auto' => 0,
            'created_by' => 'SUPERIOR', 'created_at' => '2026-11-01 10:00:00']);

        return $trip->fresh();
    }

    private function log(int $id, int $reapproval, string $created_at, string $type = 'transport', string $action = 'add'): void
    {
        DB::table('trn_dinas_change_log')->insert(['id' => $id, 'id_dinas' => 'TEST-TRIP', 'item_type' => $type, 'item_id' => 7, 'action' => $action,
            'changes' => json_encode(['kode_transport_type' => ['old' => null, 'new' => 'AIRPLANE']]), 'reapproval' => $reapproval, 'notification_pending' => 1,
            'created_by' => 'EMP', 'created_at' => $created_at]);
    }

    public function test_only_the_entries_that_sent_the_trip_back_after_the_last_approval_are_listed(): void
    {
        $this->log(1, 1, '2026-11-01 09:00:00');                     // before the approval: an earlier revision
        $this->log(2, 0, '2026-11-02 09:00:00');                     // an edit that needed no re-approval
        $this->log(3, 1, '2026-11-03 09:00:00', 'destination');
        $this->log(4, 1, '2026-11-03 09:05:00', 'transport', 'remove');

        $changes = (new DinasApprovalChangesService())->for_trip($this->trip(2));

        $this->assertSame([3, 4], array_column($changes, 'id'));
        $this->assertSame(['destination', 'transport'], array_column($changes, 'item_type'));
        $this->assertSame(['add', 'remove'], array_column($changes, 'action'));
        // Values come with their names, as present() gives them.
        $this->assertSame('Airplane', $changes[0]['changes']['kode_transport_type']['new']);
    }

    public function test_nothing_is_listed_for_a_first_revision_or_a_trip_that_is_not_waiting_for_its_manager(): void
    {
        $this->log(1, 1, '2026-11-03 09:00:00');
        $service = new DinasApprovalChangesService();

        $this->assertSame([], $service->for_trip($this->trip(1, null, 'TRIP-A')));
        $this->assertSame([], $service->for_trip($this->trip(2, '2026-11-04 09:00:00', 'TRIP-B')));
    }
}
