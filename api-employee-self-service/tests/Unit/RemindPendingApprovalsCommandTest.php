<?php

namespace Tests\Unit;

use App\Services\ApprovalReminderService;
use Tests\TestCase;

/**
 * The command's switch and exit codes. The service is a stand-in: nothing is counted or sent.
 */
class RemindPendingApprovalsCommandTest extends TestCase
{
    /** @param array{approvers: int, sent: int, already_sent: int, failed: int} $result */
    /** @param array<int, string> $expect_niks */
    private function fakeService(array $result, bool $expect_called, ?bool $expect_dry_run = null, array $expect_niks = []): void
    {
        $service = $this->createMock(ApprovalReminderService::class);
        if ($expect_called) {
            $service->expects($this->once())->method('run')->with($expect_dry_run ?? false, $expect_niks)->willReturn($result);
        } else {
            $service->expects($this->never())->method('run');
        }
        $this->app->instance(ApprovalReminderService::class, $service);
    }

    public function test_it_runs_and_reports_the_result(): void
    {
        config(['ess.approval_reminder.enabled' => true]);
        $this->fakeService(['approvers' => 5, 'sent' => 5, 'already_sent' => 0, 'failed' => 0], true);

        $this->artisan('reminders:pending-approvals')
            ->expectsOutput('approvers 5, sent 5, already sent today 0, failed 0')
            ->assertExitCode(0);
    }

    public function test_it_does_nothing_when_switched_off(): void
    {
        config(['ess.approval_reminder.enabled' => false]);
        $this->fakeService(['approvers' => 0, 'sent' => 0, 'already_sent' => 0, 'failed' => 0], false);

        $this->artisan('reminders:pending-approvals')->assertExitCode(0);
    }

    public function test_dry_run_still_counts_when_switched_off(): void
    {
        config(['ess.approval_reminder.enabled' => false]);
        $this->fakeService(['approvers' => 5, 'sent' => 0, 'already_sent' => 0, 'failed' => 0], true, true);

        $this->artisan('reminders:pending-approvals', ['--dry-run' => true])
            ->expectsOutput('[dry run] approvers 5, sent 0, already sent today 0, failed 0')
            ->assertExitCode(0);
    }

    public function test_a_failed_approver_makes_the_exit_code_1(): void
    {
        config(['ess.approval_reminder.enabled' => true]);
        $this->fakeService(['approvers' => 5, 'sent' => 4, 'already_sent' => 0, 'failed' => 1], true);

        $this->artisan('reminders:pending-approvals')->assertExitCode(1);
    }

    public function test_nik_options_are_passed_to_the_service(): void
    {
        config(['ess.approval_reminder.enabled' => true]);
        $this->fakeService(['approvers' => 2, 'sent' => 2, 'already_sent' => 0, 'failed' => 0], true, false, ['9900000004', '9900000008']);

        $this->artisan('reminders:pending-approvals', ['--nik' => ['9900000004', ' 9900000008 ', '']])->assertExitCode(0);
    }

    public function test_a_nik_with_nothing_waiting_says_so(): void
    {
        config(['ess.approval_reminder.enabled' => true]);
        $this->fakeService(['approvers' => 0, 'sent' => 0, 'already_sent' => 0, 'failed' => 0], true, false, ['9999999999']);

        $this->artisan('reminders:pending-approvals', ['--nik' => ['9999999999']])
            ->expectsOutputToContain('Nobody to remind: 9999999999')
            ->assertExitCode(0);
    }

    public function test_it_is_scheduled_daily_at_01_00_and_has_a_cron_route(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn($event) => str_contains($event->command, 'reminders:pending-approvals'));

        $this->assertCount(1, $events);
        $this->assertSame('0 1 * * *', $events->first()->expression);
        $this->assertNotNull(app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/api/cron/approval_reminder', 'POST')));
    }
}
