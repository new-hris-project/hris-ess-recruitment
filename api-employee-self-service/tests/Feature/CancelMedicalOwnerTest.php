<?php

namespace Tests\Feature;

use App\Http\Controllers\MedicalController;
use App\Models\MedicalTypeModel;
use App\Models\TrnMedicalModel;
use App\Services\MedicalSaldoService;
use App\Services\TransactionNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\Support\DinasDatabaseTestCase;

/**
 * PATCH cancel_medical: only the owner can cancel, and only a claim that is still open. In-memory SQLite, no configured server is
 * contacted; the balance and notification services are mocked because this test is about who and when, not about the balance.
 */
class CancelMedicalOwnerTest extends DinasDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->table((new MedicalTypeModel())->getTable(), ['kode', 'medical_type']);
        $this->table((new TrnMedicalModel())->getTable(), ['nik', 'kode_medical_type', 'canceled_at', 'canceled_by', 'canceled_reason', 'updated_by',
            'approved_superior_at', 'rejected_superior_at', 'approved_hrd_at', 'rejected_hrd_at',
            'cancel_requested_at', 'cancel_requested_by', 'cancel_request_reason', 'cancel_approved_at', 'cancel_rejected_at', 'cancel_rejected_by', 'cancel_rejected_reason'], true);
        DB::table((new MedicalTypeModel())->getTable())->insert(['kode' => 'MT001', 'medical_type' => 'Rawat Jalan']);
    }

    public function test_another_employee_cannot_cancel_the_claim(): void
    {
        $this->claim('OWN-1', 'OWNER');
        $this->balance_not_touched();

        $sent = $this->cancel('OWN-1', 'EMP');

        $this->assertFalse($sent['success']);
        $this->assertStringContainsString('not found', strtolower($sent['message']));
        $this->assertNull(TrnMedicalModel::find('OWN-1')->canceled_at);
    }

    public function test_a_missing_id_is_not_found(): void
    {
        $this->balance_not_touched();

        $sent = $this->cancel(null, 'EMP');

        $this->assertFalse($sent['success']);
    }

    /** @dataProvider closed_claims */
    public function test_a_claim_that_is_closed_cannot_be_canceled(string $column): void
    {
        $this->claim('EMP-1', 'EMP', [$column => '2026-11-01 10:00:00']);
        $this->balance_not_touched();

        $sent = $this->cancel('EMP-1', 'EMP');

        $this->assertFalse($sent['success']);
        $this->assertStringContainsString('already been processed', $sent['message']);
        $this->assertNotSame('Test cleanup', TrnMedicalModel::find('EMP-1')->canceled_reason);
    }

    /** @return array<string, array{string}> */
    public static function closed_claims(): array
    {
        return ['canceled' => ['canceled_at'], 'rejected by the superior' => ['rejected_superior_at'], 'rejected by HR' => ['rejected_hrd_at']];
    }

    public function test_the_owner_cancels_a_claim_the_superior_has_not_approved_at_once(): void
    {
        $this->claim('EMP-2', 'EMP');
        $release = Mockery::mock(MedicalSaldoService::class);
        $release->shouldReceive('release')->once();
        app()->instance(MedicalSaldoService::class, $release);
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldReceive('canceled')->once();
        $notify->shouldNotReceive('cancelRequested');
        app()->instance(TransactionNotificationService::class, $notify);

        $sent = $this->cancel('EMP-2', 'EMP');
        $this->assertTrue($sent['success'], json_encode($sent));

        $claim = TrnMedicalModel::find('EMP-2');
        $this->assertNotNull($claim->canceled_at);
        $this->assertSame('EMP', $claim->canceled_by);
        $this->assertSame('Test cleanup', $claim->canceled_reason);
        $this->assertNull($claim->cancel_requested_at);
    }

    /** @dataProvider approved_claims */
    public function test_an_approved_claim_only_gets_a_cancellation_request_and_stays_valid(array $approval): void
    {
        $this->claim('EMP-3', 'EMP', $approval);
        $release = Mockery::mock(MedicalSaldoService::class);
        $release->shouldNotReceive('release');
        app()->instance(MedicalSaldoService::class, $release);
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldReceive('cancelRequested')->once();
        $notify->shouldNotReceive('canceled');
        app()->instance(TransactionNotificationService::class, $notify);

        $sent = $this->cancel('EMP-3', 'EMP');
        $this->assertTrue($sent['success'], json_encode($sent));

        $claim = TrnMedicalModel::find('EMP-3');
        $this->assertNull($claim->canceled_at);
        $this->assertNotNull($claim->cancel_requested_at);
        $this->assertSame('EMP', $claim->cancel_requested_by);
        $this->assertSame('Test cleanup', $claim->cancel_request_reason);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function approved_claims(): array
    {
        $at = '2026-11-01 10:00:00';

        return ['approved by the superior' => [['approved_superior_at' => $at]], 'also approved by HR' => [['approved_superior_at' => $at, 'approved_hrd_at' => $at]]];
    }

    public function test_a_second_press_while_the_cancellation_waits_is_refused(): void
    {
        $this->claim('EMP-4', 'EMP', ['approved_superior_at' => '2026-11-01 10:00:00', 'cancel_requested_at' => '2026-11-02 09:00:00', 'cancel_requested_by' => 'EMP']);
        $this->balance_not_touched();

        $sent = $this->cancel('EMP-4', 'EMP');

        $this->assertFalse($sent['success']);
        $this->assertStringContainsString('already been requested', $sent['message']);
    }

    /** @param array<string, string> $extra */
    private function claim(string $id, string $nik, array $extra = []): void
    {
        DB::table((new TrnMedicalModel())->getTable())->insert(['id' => $id, 'nik' => $nik, 'kode_medical_type' => 'MT001'] + $extra);
    }

    /** A refused cancel must neither give a balance back nor notify anyone. */
    private function balance_not_touched(): void
    {
        $release = Mockery::mock(MedicalSaldoService::class);
        $release->shouldNotReceive('release');
        app()->instance(MedicalSaldoService::class, $release);
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldNotReceive('canceled');
        app()->instance(TransactionNotificationService::class, $notify);
    }

    /** @return array<string, mixed> the response the endpoint sent, with 'success' always set */
    private function cancel(?string $id, string $caller): array
    {
        $controller = new class($caller) extends MedicalController {
            public function __construct(private string $caller)
            {
            }

            public function getNik($token)
            {
                return $this->caller;
            }

            public function jsonTrue($param = false): never
            {
                throw new CancelMedicalSent(['success' => true] + (array) $param);
            }

            public function jsonFalse($param = false, $code = false): never
            {
                throw new CancelMedicalSent(['success' => false] + (array) $param);
            }
        };
        try {
            $controller->cancel_medical(new Request(['id' => $id, 'reason' => 'Test cleanup']));
        } catch (CancelMedicalSent $sent) {
            return $sent->payload;
        }
        $this->fail('cancel_medical() sent no response');
    }
}

class CancelMedicalSent extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
