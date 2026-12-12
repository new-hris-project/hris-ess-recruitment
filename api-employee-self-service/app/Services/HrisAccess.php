<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * HRIS (3200) decides who may still use ESS: an employee's access ends the day after the last working day or the effective
 * date of the termination, whichever comes first. ESS tokens never expire, so every request asks HRIS (GET {HRIS_ESS_URL}/access
 * with the caller's own token). full-api, option 2: asked on every request, nothing kept (a termination counts at once).
 * A no (403/401 from HRIS) refuses; HRIS not reachable refuses too (closed, never open).
 * Off only when HRIS_ESS_URL is empty (an ESS without HRIS 3200).
 */
class HrisAccess
{
    public const ACTIVE = 'active', LEFT = 'left', UNAVAILABLE = 'unavailable';

    public static function check(string $bearer, string $tokenId): string
    {
        $url = (string) config('services.hris_ess.url');
        if ($url === '') {
            return self::ACTIVE;
        }
        try {
            $r = Http::withToken($bearer)->acceptJson()->timeout(5)->get($url . '/access');
        } catch (\Throwable $e) {
            $r = null;
            Log::warning('HRIS access check failed: ' . $e::class);
        }
        if ($r !== null && $r->successful() && $r->json('data.active') === true) {
            return self::ACTIVE;
        }
        if ($r !== null && in_array($r->status(), [401, 403], true)) {
            return self::LEFT;
        }
        return self::UNAVAILABLE;
    }
}
