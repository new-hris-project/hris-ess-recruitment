<?php

namespace Tests\Feature;

use App\Models\TrnMedicalModel;
use App\Services\ApprovalRefusal;
use App\Services\MedicalCancellationService;
use App\Services\MedicalSaldoService;
use App\Services\TransactionNotificationService;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Support\DinasDatabaseTestCase;

/**
 * The superior's decision on the cancellation request of an approved medical claim. In-memory SQLite, no configured server is
 * contacted (DinasDatabaseTestCase); the balance and notification services are mocked because this test is about who decides and
 * what the decision does to the claim.
 */
class MedicalCancellationDecisionTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->table((new TrnMedicalModel())->getTable(), ['nik', 'kode_medical_type', 'approved_superior_at', 'approved_hrd_at', 'canceled_at', 'canceled_by', 'canceled_reason',
            'cancel_requested_at', 'cancel_requested_by', 'cancel_request_reason', 'cancel_approved_at', 'cancel_approved_by', 'cancel_rejected_at', 'cancel_rejected_by', 'cancel_rejected_reason', 'updated_by'], true);
        // EMP's superior is SUPERIOR (DinasDatabaseTestCase). The claim was approved by the superior and by HR, then EMP asked to cancel it.
        DB::table((new TrnMedicalModel())->getTable())->insert(['id' => 'M-1', 'nik' => 'EMP', 'kode_medical_type' => 'MT001', 'approved_superior_at' => '2026-11-01 10:00:00',
            'approved_hrd_at' => '2026-11-02 10:00:00', 'cancel_requested_at' => '2026-11-03 09:00:00', 'cancel_requested_by' => 'EMP', 'cancel_request_reason' => 'Changed my mind']);
    }

    public function test_approving_releases_the_balance_and_cancels_the_claim_as_the_requester_asked(): void
    {
        $release = Mockery::mock(MedicalSaldoService::class);
        $release->shouldReceive('release')->once();
        app()->instance(MedicalSaldoService::class, $release);
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldReceive('cancelApproved')->once();
        $notify->shouldNotReceive('cancelRejected');
        app()->instance(TransactionNotificationService::class, $notify);

        $message = app(MedicalCancellationService::class)->decide(TrnMedicalModel::find('M-1'), 'SUPERIOR', true);

        $claim = TrnMedicalModel::find('M-1');
        $this->assertStringContainsString('approved', strtolower($message));
        $this->assertNotNull($claim->canceled_at);
        $this->assertSame('EMP', $claim->canceled_by);
        $this->assertSame('Changed my mind', $claim->canceled_reason);
        $this->assertSame('SUPERIOR', $claim->cancel_approved_by);
        $this->assertNull($claim->cancel_rejected_at);
    }

    public function test_rejecting_keeps_the_claim_and_its_balance(): void
    {
        $release = Mockery::mock(MedicalSaldoService::class);
        $release->shouldNotReceive('release');
        app()->instance(MedicalSaldoService::class, $release);
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldReceive('cancelRejected')->once();
        $notify->shouldNotReceive('cancelApproved');
        app()->instance(TransactionNotificationService::class, $notify);

        app(MedicalCancellationService::class)->decide(TrnMedicalModel::find('M-1'), 'SUPERIOR', false, 'Already paid out');

        $claim = TrnMedicalModel::find('M-1');
        $this->assertNull($claim->canceled_at);
        $this->assertNull($claim->cancel_approved_at);
        $this->assertSame('SUPERIOR', $claim->cancel_rejected_by);
        $this->assertSame('Already paid out', $claim->cancel_rejected_reason);
    }

    /** @dataProvider decisions */
    public function test_only_the_employees_superior_can_decide(bool $approve): void
    {
        $release = Mockery::mock(MedicalSaldoService::class);
        $release->shouldNotReceive('release');
        app()->instance(MedicalSaldoService::class, $release);
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldNotReceive('cancelApproved');
        $notify->shouldNotReceive('cancelRejected');
        app()->instance(TransactionNotificationService::class, $notify);

        try {
            app(MedicalCancellationService::class)->decide(TrnMedicalModel::find('M-1'), 'STRANGER', $approve, 'x');
            $this->fail('A stranger decided the cancellation');
        } catch (ApprovalRefusal $refusal) {
            $this->assertSame(403, $refusal->status);
        }

        $claim = TrnMedicalModel::find('M-1');
        $this->assertNull($claim->canceled_at);
        $this->assertNull($claim->cancel_rejected_at);
    }

    /** @return array<string, array{bool}> */
    public static function decisions(): array
    {
        return ['approve' => [true], 'reject' => [false]];
    }
}
