<?php

namespace App\Audit;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Audit trail: one row per write request (plus API exports and login), saved AFTER the response is sent.
 *
 * Two ways a request ends, both covered:
 * - a normal Laravel response: terminate() runs after the response went out;
 * - jsonTrue()/jsonFalse() in BaseController send the body and call exit(), so Laravel never reaches terminate().
 *   For those a shutdown function runs (PHP calls it after exit too). For an audited request it first finishes the
 *   request so the client has its response (fastcgi_finish_request / litespeed_finish_request), then saves the row.
 *
 * handle() only notes the start time and registers the shutdown function; it never changes the request or the
 * response. Every error while auditing is caught and only written as a warning: a failed audit never changes or
 * fails the API's own response, at worst that request has no audit row. On/off with AUDIT_TRAIL in .env (default on).
 *
 * The files in app/Audit are the same in api-hris, api-users-new, api-portal-recruitment, api-recruitment-login,
 * api-employee-self-service and api-psikotes; per-API settings in config/audit.php. Registered in
 * AppServiceProvider::boot(). See docs/audit-trail.md in api-hris.
 */
class AuditTrailMiddleware
{
    public function handle(Request $request, Closure $next): mixed
    {
        try {
            if (config('audit.enabled', true)) {
                $request->attributes->set('audit_started_at', microtime(true));
                register_shutdown_function([self::class, 'onShutdown'], $request);
            }
        } catch (Throwable) {
            // never block the request
        }

        return $next($request);
    }

    /** Normal Laravel response, after it was sent. */
    public function terminate(mixed $request, mixed $response): void
    {
        try {
            if (!$request instanceof Request || $request->attributes->get('audit_done')) return;
            $request->attributes->set('audit_done', true);
            if (!config('audit.enabled', true)) return;
            self::save(new AuditEntry($request, AuditResponse::fromResponse($response)));
        } catch (Throwable $e) {
            self::warn($e);
        }
    }

    /** End of the script: after exit() in jsonTrue/jsonFalse, or after terminate() (then nothing left to do). */
    public static function onShutdown(mixed $request): void
    {
        try {
            if (!$request instanceof Request || $request->attributes->get('audit_done')) return;
            $request->attributes->set('audit_done', true);
            $entry = new AuditEntry($request, AuditResponse::fromGlobals());
            if (!$entry->isAudited()) return;

            // the body from exit() may still sit in PHP's output buffer: send it to the client before auditing,
            // so a slow or stuck audit database can never hold back or lose the response
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            } else {
                // other servers (php -S, mod_php): flush now what PHP would flush at the end anyway
                while (ob_get_level() > 0 && @ob_end_flush()) {
                    // one buffer per round
                }
                flush();
            }
            self::save($entry);
        } catch (Throwable $e) {
            self::warn($e);
        }
    }

    private static function save(AuditEntry $entry): void
    {
        try {
            $row = $entry->build();
            if ($row !== null) AuditWriter::write($row);
        } catch (Throwable $e) {
            self::warn($e);
        }
    }

    private static function warn(Throwable $e): void
    {
        try {
            Log::warning('audit trail not saved: ' . $e->getMessage());
        } catch (Throwable) {
            // nothing else to do
        }
    }
}
