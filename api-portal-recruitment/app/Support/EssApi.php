<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * full-api (12-12-2026): ESS data from api-employee-self-service (ESS_API_URL), never from the ESS databases (one owner per
 * database). Same key as the MSS notifications (X-Internal-Key = INTERNAL_API_KEY). Answers kept only within
 * the request (full-api, option 2: no cache, no delay).
 */
class EssApi
{
	/** GET portal/<path>; the data of the answer. @throws RuntimeException when ESS cannot answer */
	public static function get(string $path, array $query = []): array
	{
		$memo = $path . ':' . md5(json_encode($query));
		if (array_key_exists($memo, self::$memo)) return self::$memo[$memo];

		return self::$memo[$memo] = (function () use ($path, $query) {
			$url = config('recruitment.ess_api_url');
			$key = (string) config('recruitment.internal_api_key');
			if (!$url || $key === '') throw new RuntimeException('ESS is not set up (ESS_API_URL, INTERNAL_API_KEY).');
			try {
				$res = Http::withHeaders(['X-Internal-Key' => $key, 'User-Agent' => 'api-portal-recruitment'])->acceptJson()->timeout(20)
					->get("$url/portal/$path", $query);
			} catch (\Throwable $e) {
				Log::error('ESS API unreachable: ' . $e::class);
				throw new RuntimeException('ESS is not available, please try again later');
			}
			if (!$res->successful()) {
				Log::error("ESS API answered {$res->status()} for portal/$path");
				throw new RuntimeException('ESS is not available, please try again later');
			}

			return $res->json('data') ?? [];
		})();
	}

	/** @var array<string, array> within one request */
	private static array $memo = [];
}
