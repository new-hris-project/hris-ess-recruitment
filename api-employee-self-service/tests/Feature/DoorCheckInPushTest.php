<?php

namespace Tests\Feature;

use App\Models\NotificationModel;
use App\Models\NotificationRecipientModel;
use App\Models\TrnActivityModel;
use App\Services\DoorAttendanceService;
use App\Services\PushNotificationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

// Uses the configured dev database. trn_activity and notification* are on the default connection, so one transaction
// rolls back every write. The push is mocked: no phone is contacted.
class DoorCheckInPushTest extends TestCase
{
    private string $nik;

    private MockInterface $push;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();

        $this->push = \Mockery::mock(PushNotificationService::class);
        app()->instance(PushNotificationService::class, $this->push);

        // An employee who has been a notification recipient (so is active) and has no activity row today.
        $candidates = NotificationRecipientModel::orderByDesc('id')->limit(200)->pluck('nik')->unique()->map(fn ($nik) => (string) $nik);
        $this->nik = (string) $candidates->first(fn (string $nik) => !TrnActivityModel::where('nik', $nik)->whereDate('date', Carbon::today())->exists());
        if ($this->nik === '') {
            $this->markTestSkipped('the dev database has no employee without a trn_activity row today');
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        \Mockery::close();
        parent::tearDown();
    }

    private function pushes(): int
    {
        return NotificationModel::where('context', DoorAttendanceService::CONTEXT)->where('created_by', $this->nik)->count();
    }

    public function test_first_check_in_sends_one_push_to_the_employee_only(): void
    {
        $this->push->shouldReceive('sendToNiks')->once()->withArgs(fn (array $niks) => $niks === [$this->nik])->andReturn([]);
        $service = app(DoorAttendanceService::class);
        $at = Carbon::now();

        $this->assertStringStartsWith('created', $service->applyScan($this->nik, $at, 'in'));

        $notification = NotificationModel::where('context', DoorAttendanceService::CONTEXT)->where('created_by', $this->nik)->first();
        $this->assertNotNull($notification);
        $this->assertSame('Absen masuk Anda tercatat pukul ' . $at->format('H:i'), $notification->subtitle);
        $this->assertSame([$this->nik], NotificationRecipientModel::where('id_notification', $notification->id)->pluck('nik')->map(fn ($nik) => (string) $nik)->all());

        // Same scan again, a later "in" scan and an "out" scan: the day already has its check-in, so nothing more is sent.
        $service->applyScan($this->nik, $at, 'in');
        $service->applyScan($this->nik, $at->copy()->addMinute(), 'in');
        $service->applyScan($this->nik, $at->copy()->addMinutes(2), 'out');
        $this->assertSame(1, $this->pushes());
    }

    public function test_dry_run_and_an_old_scan_send_nothing(): void
    {
        $this->push->shouldNotReceive('sendToNiks');
        $service = app(DoorAttendanceService::class);

        $service->applyScan($this->nik, Carbon::now(), 'in', true);
        $this->assertSame(0, $this->pushes());

        // A catch-up scan: the row is still written, but nobody is told about an old check-in.
        $old = Carbon::now()->subMinutes(config('ess.door.push_max_age_minutes') + 1);
        $this->assertStringStartsWith('created', $service->applyScan($this->nik, $old, 'in'));
        $this->assertSame(0, $this->pushes());
    }

    public function test_should_notify_decision(): void
    {
        $service = app(DoorAttendanceService::class);
        $now = Carbon::parse('2026-11-10 08:30:00');
        $max = config('ess.door.push_max_age_minutes');

        $this->assertTrue($service->shouldNotify($now->copy(), $now, false));
        $this->assertTrue($service->shouldNotify($now->copy()->subMinutes($max), $now, false));
        $this->assertFalse($service->shouldNotify($now->copy()->subMinutes($max + 1), $now, false));
        $this->assertFalse($service->shouldNotify($now->copy(), $now, true));
    }
}
