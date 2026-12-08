<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\AccessKeyService;
use Illuminate\Support\Facades\Log;

/**
 * Checks the caller's ess_mobile access keys against config/access_routes.php. Runs after ValidateBearerToken,
 * which puts the NIK on the request. The key list comes from api-users-new (GET /api/access/me with the caller's
 * own token) and is cached per NIK. Mode from config/access.php: off, log (never blocks) or enforce.
 * See docs/access-check.md.
 */
class CheckAccess
{
    public function handle(Request $request, Closure $next)
    {
        $mode = config('access.mode');
        if ($mode === 'off' || $request->isMethod('OPTIONS')) return $next($request);

        $route = $this->routeName($request);
        $map = config('access_routes', []);

        if (!array_key_exists($route, $map)) {
            return $this->refuse($request, $next, $mode, "access would deny: {$this->nik($request)} $route is not in config/access_routes.php", 403);
        }

        // null = any logged-in ess_mobile user, false = no ess_mobile screen uses the route
        $needed = $map[$route];
        if ($needed === null) return $next($request);
        if ($needed === false) {
            return $this->refuse($request, $next, $mode, "access would deny: {$this->nik($request)} $route is closed (false in config/access_routes.php)", 403);
        }
        $needed = (array) $needed;

        $nik = $this->nik($request);
        $keys = $nik ? $this->keys($nik, (string) $request->bearerToken()) : null;
        if ($keys === null) {
            return $this->refuse($request, $next, $mode, "access would deny: $nik $route, access service gave no answer", 503);
        }

        if (!array_intersect($needed, $keys)) {
            return $this->refuse($request, $next, $mode, "access would deny: $nik $route needs " . implode(' or ', $needed), 403);
        }

        return $next($request);
    }

    /** "<METHOD> <uri>" as used in config/access_routes.php, e.g. "DELETE agama", "GET new_employee/{id}". */
    private function routeName(Request $request): string
    {
        $method = $request->isMethod('HEAD') ? 'GET' : $request->method();
        $uri = preg_replace('#^api/#', '', $request->route()->uri());

        return "$method $uri";
    }

    private function nik(Request $request): ?string
    {
        $nik = $request->attributes->get('nik');

        return $nik === null || $nik === '' ? null : (string) $nik;
    }

    /** The user's key list, or null when api-users-new did not give a usable answer. */
    private function keys(string $nik, string $token): ?array
    {
        return app(AccessKeyService::class)->keys($nik, $token);
    }

    /** log mode: write the warning and let the request through. enforce mode: refuse it. */
    private function refuse(Request $request, Closure $next, string $mode, string $warning, int $code)
    {
        Log::warning($warning);
        if ($mode !== 'enforce') return $next($request);

        $message = $code === 503 ? __('messages.errors.access_service_unavailable') : __('messages.errors.access_denied');

        return response()->json(['success' => false, 'data' => [], 'message' => $message], $code);
    }
}
