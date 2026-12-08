<?php

namespace Tests\Unit;

use App\Models\TrnAttendanceModel;
use App\Models\TrnCutiModel;
use App\Models\TrnDinasModel;
use App\Models\TrnIzinModel;
use App\Models\TrnMedicalModel;
use Tests\TestCase;

/**
 * The inbox (GeneralController::get_trn_approval) and the pending-approval reminder share these scopes. Only the SQL
 * text is checked: nothing is run against a database.
 */
class PendingSuperiorScopeTest extends TestCase
{
    /** The WHERE part of a query with the table prefix removed, so the test does not depend on .env. */
    private function where(string $sql): string
    {
        return trim(substr($sql, strpos($sql, ' where ') + 7));
    }

    public function test_cuti_and_izin_are_new_requests_or_pending_cancellations(): void
    {
        $expected = '`rejected_at` is null and `canceled_at` is null and (`approved_at` is null or (`cancel_requested_at` is not null and `cancel_approved_at` is null and `cancel_rejected_at` is null))';

        $this->assertSame($expected, $this->where(TrnCutiModel::query()->pendingSuperior()->toSql()));
        $this->assertSame($expected, $this->where(TrnIzinModel::query()->pendingSuperior()->toSql()));
    }

    public function test_cuti_final_stage_needs_superior_approval_and_unpaid_days(): void
    {
        $where = $this->where(TrnCutiModel::query()->pendingFinal()->toSql());

        $this->assertStringStartsWith('`approved_at` is not null and `approved_final_at` is null and `rejected_at` is null and `canceled_at` is null and exists (select * from', $where);
        $this->assertStringContainsString('`tipe` = ?', $where);
    }

    public function test_medical_is_a_new_claim_or_a_pending_cancellation(): void
    {
        $this->assertSame(
            '`rejected_superior_at` is null and `rejected_hrd_at` is null and `canceled_at` is null and (`approved_superior_at` is null or (`cancel_requested_at` is not null and `cancel_approved_at` is null and `cancel_rejected_at` is null))',
            $this->where(TrnMedicalModel::query()->pendingSuperior()->toSql())
        );
    }

    public function test_attendance_is_a_new_correction_or_a_pending_cancellation(): void
    {
        $this->assertSame(
            '`rejected_superior_at` is null and `rejected_hrd_at` is null and `canceled_at` is null and (`approved_superior_at` is null or (`cancel_requested_at` is not null and `cancel_approved_at` is null and `cancel_rejected_at` is null))',
            $this->where(TrnAttendanceModel::query()->pendingSuperior()->toSql())
        );
    }

    public function test_legacy_dinas_is_not_approved_rejected_or_canceled(): void
    {
        $this->assertSame(
            '`approved_at` is null and `rejected_at` is null and `canceled_at` is null',
            $this->where(TrnDinasModel::query()->pendingSuperior()->toSql())
        );
    }
}
