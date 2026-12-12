<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

// Keep in sync with api-hris/app/Services/AccessKeyService.php

/**
 * Access keys from api-users-new. keys(): the caller's own keys (GET /api/access/me with the caller's token), cached per NIK
 * under the same cache key as the CheckAccess middleware (every application's keys, so hris_web keys too). holders(): the NIKs
 * holding a "send email" key, which also works from cron jobs and email links. With HRIS (HRIS_ESS_URL set) HRIS answers
 * (GET {HRIS_ESS_URL}/role-holders with HRIS_ESS_SERVICE_KEY): the roles live in HRIS User Group (the user, 10-12-2026).
 * Before, it asked api-users-new /api/access/holders, which this api-users-new does not have, so OM emails reached nobody.
 * Without HRIS it still asks api-users-new.
 */
class AccessKeyService
{
    /** After api-users-new fails, holds_any() and holders() answer "nothing" for this long without calling it again. */
    private const DOWN_SECONDS = 15;

    /** The user's key list, cached per NIK, or null when api-users-new did not give a usable answer. */
    public function keys(string $nik, string $token): ?array
    {
        $cacheKey = "access_keys:$nik";
        $keys = Cache::get($cacheKey);
        if (is_array($keys)) return $keys;
        if ($token === '') return null;

        try {
            // A User-Agent containing "postman" makes api-users-new answer in plain JSON instead of encrypted
            $response = Http::withToken($token)->acceptJson()->timeout(5)
                ->withUserAgent('PostmanRuntime/access-client')
                ->get(config('services.users_api.url') . '/api/access/me');
        } catch (Throwable $e) {
            Log::warning('access check: users API unreachable: ' . $e->getMessage());
            return null;
        }

        $keys = $response->json('data.keys');
        if (!$response->ok() || !is_array($keys)) {
            Log::warning('access check: users API answered HTTP ' . $response->status());
            return null;
        }

        Cache::put($cacheKey, $keys, config('access.cache_seconds', 60));

        return $keys;
    }

    /**
     * Does the user hold at least one of these keys? Reads the token of the current request; no answer from api-users-new
     * counts as no key.
     */
    public function holds_any(string $nik, array $keys): bool
    {
        if ($nik === '') return false;
        // api-users-new just failed for this NIK: answer "no key" at once instead of waiting for the timeout again.
        $down = "access_keys_down:$nik";
        if (Cache::has($down)) return false;
        $held = $this->keys($nik, (string) request()?->bearerToken());
        if ($held === null) {
            Cache::put($down, true, self::DOWN_SECONDS);
            return false;
        }

        return (bool) array_intersect($keys, $held);
    }

    /**
     * NIKs holding $key (direct, by role, minus denies), cached for the access cache time. Only the keys api-users-new lists
     * in its holder_keys. Empty on any failure: an email that cannot find its readers is skipped, never an error.
     *
     * @return list<string>
     */
    public function holders(string $key, ?string $for = null): array
    {
        // $for: one employee (an approver key, e.g. the unpaid-leave approvers whose HRIS data scope covers that employee)
        $cacheKey = 'access_holders:' . $key . ($for !== null ? ':' . $for : '');
        $niks = Cache::get($cacheKey);
        if (is_array($niks)) return $niks;
        $down = 'access_holders_down:' . $key;
        if (Cache::has($down)) return [];

        // full-api (12-12-2026): HRIS API v1 org/role-holders (data.employee_no), the same answer as hris-ess/role-holders
        $v1 = (string) config('services.hris_api_v1.url');
        $hris = (string) config('services.hris_ess.url');
        [$who, $secret, $setting, $url, $header, $field] = $v1 !== ''
            ? ['HRIS API v1', (string) config('services.hris_api_v1.key'), 'HRIS_API_V1_KEY', $v1 . '/org/role-holders', 'X-Service-Key', 'data.employee_no']
            : ($hris !== ''
                ? ['HRIS', (string) config('services.hris_ess.service_key'), 'HRIS_ESS_SERVICE_KEY', $hris . '/role-holders', 'X-Service-Key', 'data.niks']
                : ['users API', (string) config('services.users_api.service_token'), 'ACCESS_SERVICE_TOKEN',
                    config('services.users_api.url') . '/api/access/holders', 'X-Service-Token', 'data.niks']);
        if ($secret === '') {
            Log::warning("access holders: $setting is not set, nobody gets $key");
            return [];
        }
        try {
            $response = Http::acceptJson()->timeout(5)->withHeaders([$header => $secret])->get($url, ['key' => $key] + ($for !== null ? ['employee_no' => $for] : []));
        } catch (Throwable $e) {
            Log::warning("access holders: $who unreachable for $key: " . $e->getMessage());
            Cache::put($down, true, self::DOWN_SECONDS);
            return [];
        }
        $niks = $response->json($field);
        if (!$response->ok() || !is_array($niks)) {
            Log::warning("access holders: $who answered HTTP {$response->status()} for $key");
            Cache::put($down, true, self::DOWN_SECONDS);
            return [];
        }
        $niks = array_values(array_map('strval', $niks));
        Cache::put($cacheKey, $niks, config('access.cache_seconds', 60));

        return $niks;
    }
}
