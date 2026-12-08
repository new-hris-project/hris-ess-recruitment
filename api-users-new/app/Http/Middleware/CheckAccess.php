<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Route guard: ->middleware('access:application.module.feature.action'). Must run after validateBearerToken,
 * which sets the NIK. Returns 403 when the user does not hold the key.
 */
class CheckAccess
{
    public function handle(Request $request, Closure $next, string $key)
    {
        $nik = $request->attributes->get('nik');
        if (!$nik) {
            return response()->json(['success' => false, 'data' => [], 'message' => 'Token Invalid'], 401);
        }

        if (!Access::has((string) $nik, $key)) {
            // a key nobody created can never be held: most likely a typo in the route
            if (!Access::keyExists($key)) Log::warning("access guard uses a key that is not in the catalog: $key");
            return response()->json(['success' => false, 'data' => [], 'message' => 'Ops.. Access Denied'], 403);
        }

        return $next($request);
    }
}
