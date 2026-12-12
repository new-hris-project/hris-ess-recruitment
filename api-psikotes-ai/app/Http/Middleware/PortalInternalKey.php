<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** full-api (12-12-2026): only the recruitment portal server (header X-Internal-Key = INTERNAL_API_KEY) reaches api/internal/portal/*. */
class PortalInternalKey
{
    public function handle(Request $request, Closure $next)
    {
        $key = (string) config('internal.portal_key');
        $given = (string) $request->header('X-Internal-Key', '');
        if ($key === '' || $given === '' || ! hash_equals($key, $given)) {
            return response()->json(['success' => false, 'message' => 'Not found.'], 404);
        }

        return $next($request);
    }
}
