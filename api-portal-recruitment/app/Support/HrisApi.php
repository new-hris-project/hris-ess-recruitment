<?php

namespace App\Support;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * full-api: the HRIS API v1 (hris-backend docs/KONTRAK-API-FULL-API.md) with the key of the portal (X-Service-Key,
 * HRIS_API_V1_KEY; scopes employees.search, masters.read, masters.payroll, org.read, payroll.periods, payroll.criteria). Errors never log a NIK.
 */
class HrisApi
{
	public const PAGE = 500;

	/** GET one path; the decoded body. @throws RuntimeException when HRIS cannot answer */
	public static function get(string $path, array $query = []): array
	{
		try {
			$res = self::client()->get($path, $query);
		} catch (\Throwable $e) {
			Log::error('HRIS API v1 unreachable: ' . $e::class);
			throw new RuntimeException('HRIS is not available, please try again later');
		}
		if (!$res->successful()) {
			Log::error('HRIS API v1 answered ' . $res->status() . ' for ' . strtok($path, '/?'));
			throw new RuntimeException('HRIS is not available, please try again later');
		}

		return $res->json() ?? [];
	}

	/** POST a JSON body; the decoded body. @throws RuntimeException when HRIS cannot answer */
	public static function post(string $path, array $body): array
	{
		try {
			$res = self::client()->post($path, $body);
		} catch (\Throwable $e) {
			Log::error('HRIS API v1 unreachable: ' . $e::class);
			throw new RuntimeException('HRIS is not available, please try again later');
		}
		if (!$res->successful()) {
			Log::error('HRIS API v1 answered ' . $res->status() . ' for ' . strtok($path, '/?'));
			throw new RuntimeException('HRIS is not available, please try again later');
		}

		return $res->json() ?? [];
	}

	/** Every row of a paged list. @throws RuntimeException */
	public static function all(string $path, array $query = []): array
	{
		$rows = [];
		for ($page = 1; $page <= 1000; $page++) {
			$res = self::get($path, $query + ['page' => $page, 'per_page' => self::PAGE]);
			$data = $res['data'] ?? [];
			array_push($rows, ...$data);
			if ($data === [] || count($rows) >= (int) ($res['meta']['total'] ?? 0)) {
				break;
			}
		}

		return $rows;
	}

	/** The same GET for many queries at once: key => decoded body. @throws RuntimeException */
	public static function pool(string $path, array $queries, int $concurrency = 10): array
	{
		$out = [];
		foreach (array_chunk($queries, $concurrency, true) as $chunk) {
			$responses = Http::pool(fn (Pool $pool) => array_map(
				fn ($key) => self::client($pool->as((string) $key))->get($path, $chunk[$key]),
				array_keys($chunk)
			));
			foreach (array_keys($chunk) as $key) {
				$res = $responses[(string) $key] ?? null;
				if ($res instanceof \Throwable || $res === null || !$res->successful()) {
					Log::error('HRIS API v1 failed for ' . strtok($path, '/?'));
					throw new RuntimeException('HRIS is not available, please try again later');
				}
				$out[$key] = $res->json() ?? [];
			}
		}

		return $out;
	}

	/**
	 * Different GETs at the same time: key => [path, query] gives key => decoded body (null when HRIS does not know the path).
	 * @throws RuntimeException
	 */
	public static function together(array $calls): array
	{
		$responses = Http::pool(fn (Pool $pool) => array_map(
			fn ($key) => self::client($pool->as((string) $key))->get($calls[$key][0], $calls[$key][1] ?? []),
			array_keys($calls)
		));
		$out = [];
		foreach ($calls as $key => [$path]) {
			$res = $responses[(string) $key] ?? null;
			if ($res instanceof \Throwable || $res === null || (!$res->successful() && $res->status() !== 404)) {
				Log::error('HRIS API v1 ' . ($res instanceof \Illuminate\Http\Client\Response ? 'answered ' . $res->status() : 'unreachable') . ' for ' . strtok($path, '/?'));
				throw new RuntimeException('HRIS is not available, please try again later');
			}
			$out[$key] = $res->successful() ? ($res->json() ?? []) : null;
		}

		return $out;
	}

	private static function client($request = null)
	{
		$url = (string) config('services.hris_api_v1.url');
		$key = (string) config('services.hris_api_v1.key');
		if ($url === '' || $key === '') {
			throw new RuntimeException('HRIS is not available, please try again later');
		}

		return ($request ?? Http::getFacadeRoot())->baseUrl($url)
			->withHeaders(['X-Service-Key' => $key, 'User-Agent' => 'api-portal-recruitment'])
			->acceptJson()->timeout(30);
	}
}
