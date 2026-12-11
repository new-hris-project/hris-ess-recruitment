<?php

namespace Tests\Feature;

use App\Http\Controllers\AttendanceController;
use App\Models\TrnAttendanceModel;
use App\Models\TrnGajiFinalModel;
use App\Services\TransactionNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\Support\DinasDatabaseTestCase;

/**
 * PATCH cancel_attendance: only the owner can cancel. An attendance the superior has not approved is canceled at once; an approved
 * one only gets a cancellation request (and not at all once the salary of that month is posted). In-memory SQLite, no configured
 * server is contacted; the notification service is mocked because this test is about who and when.
 */
class CancelAttendanceTest extends DinasDatabaseTestCase
{
    private const APPROVED = '2026-11-02 10:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->table((new TrnAttendanceModel())->getTable(), ['nik', 'date', 'time_in', 'time_out', 'approved_superior_at', 'rejected_superior_at', 'rejected_hrd_at',
            'canceled_at', 'canceled_by', 'canceled_reason', 'cancel_requested_at', 'cancel_requested_by', 'cancel_request_reason', 'cancel_approved_at',
            'cancel_rejected_at', 'cancel_rejected_by', 'cancel_rejected_reason', 'updated_by']);
        // The payroll table lives in another database ("payroll_2026"."trn_gaji_final"): SQLite needs one attached under that name.
        $gaji = (new TrnGajiFinalModel())->getTable();
        if (str_contains($gaji, '.')) {
            DB::connection('ess_transaction')->statement("ATTACH DATABASE ':memory:' AS ".explode('.', $gaji)[0]);
        }
        $this->table($gaji, ['nik', 'tanggal_periode', 'tanggal_posting']);
    }

    public function test_another_employee_cannot_cancel_the_attendance(): void
    {
        $id = $this->attendance('OWNER');
        $this->nobody_is_told();

        $sent = $this->cancel($id, 'EMP');

        $this->assertFalse($sent['success']);
        $this->assertStringContainsString('not found', strtolower($sent['message']));
        $this->assertNull(TrnAttendanceModel::find($id)->canceled_at);
    }

    public function test_an_attendance_the_superior_has_not_approved_is_canceled_at_once(): void
    {
        $id = $this->attendance('EMP');
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldReceive('canceled')->once();
        $notify->shouldNotReceive('cancelRequested');
        app()->instance(TransactionNotificationService::class, $notify);

        $sent = $this->cancel($id, 'EMP');

        $this->assertTrue($sent['success'], json_encode($sent));
        $row = TrnAttendanceModel::find($id);
        $this->assertNotNull($row->canceled_at);
        $this->assertSame('EMP', $row->canceled_by);
        $this->assertSame('Typo in the time', $row->canceled_reason);
        $this->assertNull($row->cancel_requested_at);
    }

    public function test_an_approved_attendance_only_gets_a_cancellation_request_and_stays_valid(): void
    {
        $id = $this->attendance('EMP', ['approved_superior_at' => self::APPROVED]);
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldReceive('cancelRequested')->once();
        $notify->shouldNotReceive('canceled');
        app()->instance(TransactionNotificationService::class, $notify);

        $sent = $this->cancel($id, 'EMP');

        $this->assertTrue($sent['success'], json_encode($sent));
        $row = TrnAttendanceModel::find($id);
        $this->assertNull($row->canceled_at);
        $this->assertNotNull($row->cancel_requested_at);
        $this->assertSame('EMP', $row->cancel_requested_by);
        $this->assertSame('Typo in the time', $row->cancel_request_reason);
    }

    public function test_an_approved_attendance_cannot_be_canceled_once_the_salary_of_that_month_is_posted(): void
    {
        $id = $this->attendance('EMP', ['approved_superior_at' => self::APPROVED]);
        // full-api: HRIS answers which payroll periods of EMP are posted (GET /hris-api/v1/payroll/periods)
        config(['services.hris_api_v1.url' => 'http://hris.test/hris-api/v1', 'services.hris_api_v1.key' => 'test-key']);
        \Illuminate\Support\Facades\Http::fake(['hris.test/hris-api/v1/payroll/periods*' => \Illuminate\Support\Facades\Http::response(['data' => [
            ['code' => 'S-2026-11', 'type' => 'Salary', 'period' => '2026-11', 'status' => 'Posted']]])]);
        $this->nobody_is_told();

        $sent = $this->cancel($id, 'EMP');

        $this->assertFalse($sent['success']);
        $this->assertStringContainsString('salary', strtolower($sent['message']));
        $this->assertNull(TrnAttendanceModel::find($id)->cancel_requested_at);
    }

    public function test_a_second_press_while_the_cancellation_waits_is_refused(): void
    {
        $id = $this->attendance('EMP', ['approved_superior_at' => self::APPROVED, 'cancel_requested_at' => '2026-11-03 09:00:00', 'cancel_requested_by' => 'EMP']);
        $this->nobody_is_told();

        $sent = $this->cancel($id, 'EMP');

        $this->assertFalse($sent['success']);
        $this->assertStringContainsString('already been requested', $sent['message']);
    }

    /** @dataProvider closed_attendance */
    public function test_a_canceled_or_rejected_attendance_cannot_be_canceled(string $column): void
    {
        $id = $this->attendance('EMP', [$column => self::APPROVED]);
        $this->nobody_is_told();

        $sent = $this->cancel($id, 'EMP');

        $this->assertFalse($sent['success']);
        $this->assertStringContainsString('already been processed', $sent['message']);
    }

    /** @return array<string, array{string}> */
    public static function closed_attendance(): array
    {
        return ['canceled' => ['canceled_at'], 'rejected by the superior' => ['rejected_superior_at'], 'rejected by HR' => ['rejected_hrd_at']];
    }

    /** @param array<string, string> $extra */
    private function attendance(string $nik, array $extra = []): int
    {
        return DB::table((new TrnAttendanceModel())->getTable())->insertGetId(['nik' => $nik, 'date' => '2026-11-02', 'time_in' => '08:00:00', 'time_out' => '17:00:00'] + $extra);
    }

    /** A refused cancel must not tell anyone. */
    private function nobody_is_told(): void
    {
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldNotReceive('canceled');
        $notify->shouldNotReceive('cancelRequested');
        app()->instance(TransactionNotificationService::class, $notify);
    }

    /** @return array<string, mixed> the response the endpoint sent, with 'success' always set */
    private function cancel(int $id, string $caller): array
    {
        $controller = new class($caller) extends AttendanceController {
            public function __construct(private string $caller)
            {
            }

            public function getNik($token)
            {
                return $this->caller;
            }

            public function jsonTrue($param = false): never
            {
                throw new CancelAttendanceSent(['success' => true] + (array) $param);
            }

            public function jsonFalse($param = false, $code = false): never
            {
                throw new CancelAttendanceSent(['success' => false] + (array) $param);
            }
        };
        try {
            $controller->cancel_attendance(new Request(['id' => $id, 'reason' => 'Typo in the time']));
        } catch (CancelAttendanceSent $sent) {
            return $sent->payload;
        }
        $this->fail('cancel_attendance() sent no response');
    }
}

class CancelAttendanceSent extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
