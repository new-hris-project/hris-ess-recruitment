<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * HRIS (3200) decides who may still use ESS: an employee's access ends the day after the last working day or the effective
 * date of the termination, whichever comes first. ESS tokens never expire, so every request asks HRIS (GET {HRIS_ESS_URL}/access
 * with the caller's own token). A yes is kept for one minute. A no (403/401 from HRIS) refuses at once. When HRIS cannot be
 * reached, a yes from the last hour still counts; otherwise the request is refused (closed, never open).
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
        $key = 'hris_access:' . $tokenId;
        if (Cache::get($key) === self::ACTIVE) {
            return self::ACTIVE;
        }
        try {
            $r = Http::withToken($bearer)->acceptJson()->timeout(5)->get($url . '/access');
        } catch (\Throwable $e) {
            $r = null;
            Log::warning('HRIS access check failed: ' . $e::class);
        }
        if ($r !== null && $r->successful() && $r->json('data.active') === true) {
            Cache::put($key, self::ACTIVE, 60);
            Cache::put($key . ':last', time(), 3600);
            return self::ACTIVE;
        }
        if ($r !== null && in_array($r->status(), [401, 403], true)) {
            Cache::forget($key . ':last');
            return self::LEFT;
        }
        return Cache::has($key . ':last') ? self::ACTIVE : self::UNAVAILABLE;
    }
}
