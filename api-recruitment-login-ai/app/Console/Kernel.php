<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // The host's cron curls POST /cron/run every minute, which runs this schedule inside the web request. So every task is a
        // closure (run in this process): a ->command() task would start a separate `php` process, which web PHP on shared hosting
        // may not be allowed to do.
        $schedule->call(fn() => Artisan::call('candidate-accounts:purge'))
            ->name('candidate-accounts-purge')
            ->dailyAt('01:00')
            ->withoutOverlapping(30);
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
