<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();

        // Pending-approval reminder to approvers, 01:00 in the app timezone (Asia/Jakarta). The command checks its own on/off switch.
        $schedule->command('reminders:pending-approvals')->dailyAt('01:00')->withoutOverlapping();

        // Door attendance from ZKBioSecurity; off until ESS_DOOR_SYNC_ENABLED=true.
        $schedule->command('door:sync')->everyMinute()->withoutOverlapping()
            ->when(fn() => config('ess.door.enabled'));
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
