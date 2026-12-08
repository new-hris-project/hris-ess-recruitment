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
        // The host's cron curls POST /cron/run every minute (docs/cron-setup.md), which runs this schedule inside the web request.
        // So every task is a closure (run in this process): a ->command() task would start a separate `php` process, which web PHP
        // on shared hosting may not be allowed to do.

        // The email queue's leftovers (spec 2026-10-26-email-queue-design.md): retries a minute apart and jobs whose process died
        // after the answer. Stops when the queue is empty or after 50 s, never two at once.
        $schedule->call(fn() => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3]))
            ->name('email-queue')
            ->everyMinute()
            ->withoutOverlapping(5);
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
