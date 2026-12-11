<?php

namespace Tests\Feature;

use App\Models\ActivityModel;
use App\Models\TrnActivityModel;
use App\Models\TrnAttendanceModel;
use App\Models\TrnGajiFinalModel;
use App\Services\ApprovalRefusal;
use App\Services\AttendanceCancellationService;
use App\Services\TransactionNotificationService;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Support\DinasDatabaseTestCase;

/**
 * The superior's decision on the cancellation request of an approved attendance correction. In-memory SQLite, no configured server is
 * contacted (DinasDatabaseTestCase); the notification service is mocked because this test is about who decides, when it is refused
 * and what the decision does to the attendance and to the day's presence row.
 */
class AttendanceCancellationDecisionTest extends DinasDatabaseTestCase
{
    private int $attendance_id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->table((new TrnAttendanceModel())->getTable(), ['nik', 'date', 'time_in', 'time_out', 'approved_superior_at', 'canceled_at', 'canceled_by', 'canceled_reason',
            'cancel_requested_at', 'cancel_requested_by', 'cancel_request_reason', 'cancel_approved_at', 'cancel_approved_by', 'cancel_rejected_at', 'cancel_rejected_by',
            'cancel_rejected_reason', 'updated_by']);
        $this->table((new ActivityModel())->getTable(), ['kode', 'kategori', 'is_present', 'is_late']);
        $this->table((new TrnActivityModel())->getTable(), ['nik', 'date', 'kode_activity', 'time_in', 'time_out']);
        // The payroll table lives in another database ("payroll_2026"."trn_gaji_final"): SQLite needs one attached under that name.
        $gaji = (new TrnGajiFinalModel())->getTable();
        if (str_contains($gaji, '.')) {
            DB::connection('ess_transaction')->statement("ATTACH DATABASE ':memory:' AS ".explode('.', $gaji)[0]);
        }
        $this->table($gaji, ['nik', 'tanggal_periode', 'tanggal_posting']);

        DB::table((new ActivityModel())->getTable())->insert([
            ['kode' => 'HADIR', 'kategori' => 'kehadiran', 'is_present' => 1, 'is_late' => 0],
            ['kode' => 'TELAT', 'kategori' => 'kehadiran', 'is_present' => 0, 'is_late' => 1],
            ['kode' => 'CUTI', 'kategori' => 'cuti', 'is_present' => 0, 'is_late' => 0],
        ]);
        // EMP's superior is SUPERIOR (DinasDatabaseTestCase). EMP's correction for 2 Nov was approved, then EMP asked to cancel it.
        $this->attendance_id = DB::table((new TrnAttendanceModel())->getTable())->insertGetId(['nik' => 'EMP', 'date' => '2026-11-02', 'time_in' => '08:00:00', 'time_out' => '17:00:00',
            'approved_superior_at' => '2026-11-03 10:00:00', 'cancel_requested_at' => '2026-11-04 09:00:00', 'cancel_requested_by' => 'EMP', 'cancel_request_reason' => 'Typo in the time']);
    }

    public function test_approving_cancels_the_attendance_as_the_requester_asked_and_removes_the_presence_it_wrote(): void
    {
        $this->presence('EMP', 'TELAT', '08:00:00', '17:00:00');
        $this->presence('EMP', 'CUTI', '08:00:00', '17:00:00');
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldReceive('cancelApproved')->once();
        $notify->shouldNotReceive('cancelRejected');
        app()->instance(TransactionNotificationService::class, $notify);

        $message = app(AttendanceCancellationService::class)->decide(TrnAttendanceModel::find($this->attendance_id), 'SUPERIOR', true);

        $row = TrnAttendanceModel::find($this->attendance_id);
        $this->assertStringContainsString('approved', strtolower($message));
        $this->assertNotNull($row->canceled_at);
        $this->assertSame('EMP', $row->canceled_by);
        $this->assertSame('Typo in the time', $row->canceled_reason);
        $this->assertSame('SUPERIOR', $row->cancel_approved_by);
        $this->assertSame(['CUTI'], TrnActivityModel::pluck('kode_activity')->all(), 'only the presence row goes, a leave row of that day stays');
    }

    public function test_a_presence_row_that_no_longer_shows_this_correction_is_left_alone(): void
    {
        $this->presence('EMP', 'HADIR', '07:45:00', '17:30:00');
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldReceive('cancelApproved')->once();
        app()->instance(TransactionNotificationService::class, $notify);

        app(AttendanceCancellationService::class)->decide(TrnAttendanceModel::find($this->attendance_id), 'SUPERIOR', true);

        $this->assertNotNull(TrnAttendanceModel::find($this->attendance_id)->canceled_at);
        $this->assertSame(1, TrnActivityModel::count());
    }

    public function test_approving_is_refused_once_the_salary_of_that_month_is_posted(): void
    {
        $this->presence('EMP', 'HADIR', '08:00:00', '17:00:00');
        // full-api: HRIS answers which payroll periods of EMP are posted (GET /hris-api/v1/payroll/periods)
        config(['services.hris_api_v1.url' => 'http://hris.test/hris-api/v1', 'services.hris_api_v1.key' => 'test-key']);
        \Illuminate\Support\Facades\Http::fake(['hris.test/hris-api/v1/payroll/periods*' => \Illuminate\Support\Facades\Http::response(['data' => [
            ['code' => 'S-2026-11', 'type' => 'Salary', 'period' => '2026-11', 'status' => 'Posted']]])]);
        $this->nobody_is_told();

        try {
            app(AttendanceCancellationService::class)->decide(TrnAttendanceModel::find($this->attendance_id), 'SUPERIOR', true);
            $this->fail('The cancellation was approved after payroll was posted');
        } catch (ApprovalRefusal $refusal) {
            $this->assertStringContainsString('salary', strtolower($refusal->getMessage()));
        }

        $this->assertNull(TrnAttendanceModel::find($this->attendance_id)->canceled_at);
        $this->assertSame(1, TrnActivityModel::count());
    }

    public function test_rejecting_keeps_the_attendance_and_its_presence_row(): void
    {
        $this->presence('EMP', 'HADIR', '08:00:00', '17:00:00');
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldReceive('cancelRejected')->once();
        $notify->shouldNotReceive('cancelApproved');
        app()->instance(TransactionNotificationService::class, $notify);

        app(AttendanceCancellationService::class)->decide(TrnAttendanceModel::find($this->attendance_id), 'SUPERIOR', false, 'Keep it');

        $row = TrnAttendanceModel::find($this->attendance_id);
        $this->assertNull($row->canceled_at);
        $this->assertSame('SUPERIOR', $row->cancel_rejected_by);
        $this->assertSame('Keep it', $row->cancel_rejected_reason);
        $this->assertSame(1, TrnActivityModel::count());
    }

    /** @dataProvider decisions */
    public function test_only_the_employees_superior_can_decide(bool $approve): void
    {
        $this->nobody_is_told();

        try {
            app(AttendanceCancellationService::class)->decide(TrnAttendanceModel::find($this->attendance_id), 'STRANGER', $approve, 'x');
            $this->fail('A stranger decided the cancellation');
        } catch (ApprovalRefusal $refusal) {
            $this->assertSame(403, $refusal->status);
        }

        $this->assertNull(TrnAttendanceModel::find($this->attendance_id)->canceled_at);
        $this->assertNull(TrnAttendanceModel::find($this->attendance_id)->cancel_rejected_at);
    }

    /** @return array<string, array{bool}> */
    public static function decisions(): array
    {
        return ['approve' => [true], 'reject' => [false]];
    }

    private function presence(string $nik, string $activity, string $in, string $out): void
    {
        DB::table((new TrnActivityModel())->getTable())->insert(['nik' => $nik, 'date' => '2026-11-02', 'kode_activity' => $activity, 'time_in' => $in, 'time_out' => $out]);
    }

    private function nobody_is_told(): void
    {
        $notify = Mockery::mock(TransactionNotificationService::class);
        $notify->shouldNotReceive('cancelApproved');
        $notify->shouldNotReceive('cancelRejected');
        app()->instance(TransactionNotificationService::class, $notify);
    }
}
