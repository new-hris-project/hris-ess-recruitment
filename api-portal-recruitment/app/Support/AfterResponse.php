<?php

namespace App\Support;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the queued emails right after the answer (spec 2026-10-26-email-queue-design.md). BaseController::exit() ends every answer
 * with PHP exit(), so Laravel's terminate() / afterResponse() never run; a shutdown function does. It hands the answer to the client
 * first (LiteSpeed: litespeed_finish_request; PHP-FPM: fastcgi_finish_request; neither: the output is flushed), then works
 * through the queue. What it cannot finish (a retry waiting its minute, a process killed mid-send) is left to the scheduler's
 * queue:work, run every minute by the host's cron through POST /cron/run (Console\Kernel::schedule).
 *
 * On the sync connection there is no queue: dispatch() keeps the jobs of the request and runs them after the answer, one try each
 * (16-12-2026: every recruitment button that emails answered only after the mail server, about 3 seconds). In the console and in
 * tests a sync job still runs at once.
 */
class AfterResponse
{
	private static bool $registered = false;
	/** @var object[] jobs of this request on the sync connection */
	private static array $jobs = [];

	/** Dispatches a job whose result the answer does not need. Call it after the commit (DB::afterCommit). */
	public static function dispatch(object ...$jobs): void
	{
		if (self::sendsNow() || config('queue.default') !== 'sync') {
			foreach ($jobs as $job) app(Dispatcher::class)->dispatch($job);
			self::workQueue();
			return;
		}
		array_push(self::$jobs, ...$jobs);
		self::register();
	}

	/** True when dispatch() runs the job right there: the sync connection in the console or a test. */
	public static function sendsNow(): bool
	{
		return config('queue.default') === 'sync' && app()->runningInConsole();
	}

	/** Call after a job was dispatched in this request. Once per request; nothing on the sync connection (see dispatch()). */
	public static function workQueue(): void
	{
		if (config('queue.default') !== 'sync') self::register();
	}

	private static function register(): void
	{
		if (self::$registered) return;
		self::$registered = true;

		// an answer that is returned (not exit()) has no length yet; with it the client is done without the end of the connection
		Event::listen(RequestHandled::class, function (RequestHandled $event) {
			$body = $event->response->getContent();
			if (is_string($body) && !$event->response->headers->has('Content-Length')) $event->response->headers->set('Content-Length', (string) strlen($body));
		});
		register_shutdown_function(function () {
			ignore_user_abort(true);
			// a shutdown function still counts against max_execution_time
			@set_time_limit(config('queue.default') === 'sync' ? 300 : 60);
			self::finishResponse();

			if (config('queue.default') === 'sync') {
				while (($job = array_shift(self::$jobs)) !== null) {
					try {
						app(Dispatcher::class)->dispatch($job);
					} catch (Throwable $e) {
						Log::warning('Job after the answer failed (' . $job::class . "): {$e->getMessage()}");
					}
				}
				return;
			}
			try {
				Artisan::call('queue:work', ['connection' => config('queue.default'), '--stop-when-empty' => true, '--max-time' => 30, '--tries' => 3]);
			} catch (Throwable $e) {
				Log::warning("Queue run after the answer failed: {$e->getMessage()}");
			}
		});
	}

	/** Hands the answer to the client: for work in a shutdown function. */
	public static function finishResponse(): void
	{
		while (ob_get_level() > 0 && @ob_end_flush()) {
			// one buffer per round
		}
		flush();
		if (function_exists('litespeed_finish_request')) litespeed_finish_request();
		elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
	}
}
