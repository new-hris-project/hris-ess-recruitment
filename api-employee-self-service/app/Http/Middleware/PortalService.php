<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * full-api (12-12-2026): the recruitment portal asks ESS for ESS data it used to read from the ESS databases (one owner per
 * database). Server to server, the same key as POST internal/notification: the header X-Internal-Key must equal the portal's
 * INTERNAL_API_KEY (services.portal_recruitment.internal_key), else 404 like an unknown route. jsonTrue answers without encryption for these routes (BaseController::exitInternal).
 */
class PortalService
{
    public const SERVICE = 'portal_service_call';

    public function handle(Request $request, Closure $next)
    {
        $key = (string) config('services.portal_recruitment.internal_key');
        if ($key === '' || !hash_equals($key, (string) $request->header('X-Internal-Key'))) {
            return response()->json(["success" => false, "message" => __('messages.errors.not_found'), "code" => 404], 404);
        }
        $request->attributes->set(self::SERVICE, true);

        return $next($request);
    }
}
