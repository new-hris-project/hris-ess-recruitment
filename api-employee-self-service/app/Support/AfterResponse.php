<?php

namespace App\Support;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Work the caller does not wait for (emails, phone pushes): it runs after the answer was sent. One email takes about 3 seconds to
 * reach the mail server, so Submit, Cancel, Approve and Reject waited for it, in the app and in HRIS (16-12-2026). It needs no queue
 * worker and no table. BaseController::exit() ends an answer with PHP exit(), so Laravel's terminating() never runs: a shutdown
 * function does. A console command (and a test) runs the work at once. A failure is only logged: the answer has gone.
 */
class AfterResponse
{
    /** @var array<int, callable> */
    private static array $work = [];
    private static bool $registered = false;

    public static function run(callable $work): void
    {
        if (app()->runningInConsole()) {
            $work();

            return;
        }
        if (! self::$registered) {
            self::$registered = true;
            // an answer that is returned (not exit()) has no length yet; with it the client is done without the end of the connection
            Event::listen(RequestHandled::class, function (RequestHandled $event): void {
                $body = $event->response->getContent();
                if (is_string($body) && ! $event->response->headers->has('Content-Length')) {
                    $event->response->headers->set('Content-Length', (string) strlen($body));
                }
            });
            register_shutdown_function([self::class, 'finish']);
        }
        self::$work[] = $work;
    }

    /** End of the script: hands the answer to the client, then does the work in the order it was asked. */
    public static function finish(): void
    {
        ignore_user_abort(true);
        @set_time_limit(300);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } else {
            while (ob_get_level() > 0 && @ob_end_flush()) {
                // one buffer per round
            }
            flush();
        }
        while (($work = array_shift(self::$work)) !== null) {
            try {
                $work();
            } catch (Throwable $e) {
                Log::error('Work after the answer failed: '.$e->getMessage());
            }
        }
    }
}
