<?php

namespace App\Support;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * full-api: the HRIS API v1 (hris-backend docs/KONTRAK-API-FULL-API.md) with the key of api-ess (X-Service-Key,
 * HRIS_API_V1_KEY). full-api, option 2: asked at the time of each request (app/Hris/HrisLive), no copy. Errors never log a NIK.
 */
class HrisApi
{
	public const PAGE = 500;

	/** Every row of a paged list (employees, masters/*, org/slots). @throws RuntimeException */
	public static function all(string $path, array $query = []): array
	{
		$rows = [];
		for ($page = 1; $page <= 1000; $page++) {
			$res = self::get($path, $query + ['page' => $page, 'per_page' => self::PAGE]);
			$data = $res['data'] ?? [];
			array_push($rows, ...$data);
			$total = (int) ($res['meta']['total'] ?? count($rows));
			if ($data === [] || count($rows) >= $total) {
				break;
			}
		}

		return $rows;
	}

	/** GET one path; ['data' => ...]. @throws RuntimeException */
	public static function get(string $path, array $query = []): array
	{
		try {
			$res = self::client()->get($path, $query);
		} catch (\Throwable $e) {
			Log::error('HRIS API v1 unreachable: ' . $e::class);
			throw new RuntimeException('HRIS is not reachable.');
		}
		if (!$res->successful()) {
			Log::error('HRIS API v1 answered ' . $res->status() . ' for ' . strtok($path, '/?'));
			throw new RuntimeException('HRIS answered ' . $res->status() . ' for ' . strtok($path, '/?') . '.');
		}

		return $res->json() ?? [];
	}

	/** POST one path with a JSON body (a value that must not be in a URL, such as a card number); ['data' => ...]. @throws RuntimeException */
	public static function post(string $path, array $body): array
	{
		try {
			$res = self::client()->post($path, $body);
		} catch (\Throwable $e) {
			Log::error('HRIS API v1 unreachable: ' . $e::class);
			throw new RuntimeException('HRIS is not reachable.');
		}
		if (!$res->successful()) {
			Log::error('HRIS API v1 answered ' . $res->status() . ' for ' . strtok($path, '/?'));
			throw new RuntimeException('HRIS answered ' . $res->status() . ' for ' . strtok($path, '/?') . '.');
		}

		return $res->json() ?? [];
	}

	/** POST one path and give the answer as it is, also a refusal (its reason is for the employee). @throws RuntimeException when HRIS is not reachable */
	public static function send(string $path, array $body): Response
	{
		try {
			$res = self::client()->timeout(60)->post($path, $body);
		} catch (\Throwable $e) {
			Log::error('HRIS API v1 unreachable: ' . $e::class);
			throw new RuntimeException('HRIS is not reachable.');
		}
		if (!$res->successful()) {
			Log::info('HRIS API v1 answered ' . $res->status() . ' for ' . strtok($path, '/?'));
		}

		return $res;
	}

	/**
	 * Different GETs at the same time: key => [path, query] gives key => decoded body (null when HRIS does not know the path).
	 * @throws RuntimeException
	 */
	public static function together(array $calls): array
	{
		$responses = Http::pool(fn (Pool $pool) => array_map(
			fn ($key) => self::client($pool->as((string) $key))->get($calls[$key][0], $calls[$key][1] ?? []), array_keys($calls)));
		$out = [];
		foreach ($calls as $key => [$path]) {
			$res = $responses[(string) $key] ?? null;
			if ($res instanceof \Throwable || $res === null) {
				Log::error('HRIS API v1 unreachable for ' . strtok($path, '/?'));
				throw new RuntimeException('HRIS is not reachable.');
			}
			if (!$res->successful() && $res->status() !== 404) {
				Log::error('HRIS API v1 answered ' . $res->status() . ' for ' . strtok($path, '/?'));
				throw new RuntimeException('HRIS answered ' . $res->status() . ' for ' . strtok($path, '/?') . '.');
			}
			$out[$key] = $res->successful() ? ($res->json() ?? []) : null;
		}

		return $out;
	}

	/** all() of several paged lists, their first pages at the same time: key => [path, query] gives key => rows. @throws RuntimeException */
	public static function allTogether(array $calls): array
	{
		$out = [];
		foreach (self::together(array_map(fn ($c) => [$c[0], ($c[1] ?? []) + ['page' => 1, 'per_page' => self::PAGE]], $calls)) as $key => $res) {
			$rows = $res['data'] ?? [];
			$out[$key] = $res !== null && count($rows) >= (int) ($res['meta']['total'] ?? count($rows)) ? $rows : self::all($calls[$key][0], $calls[$key][1] ?? []);
		}

		return $out;
	}

	/**
	 * Several masters in one call (GET masters-bundle, 17-12-2026): name => rows, the same rows as masters/{name}; $codes = only
	 * the records with these codes. An HRIS without masters-bundle is asked per master, as before. @throws RuntimeException
	 */
	public static function masters(array $names, ?array $codes = null): array
	{
		$names = array_values(array_unique($names));
		$query = ['names' => implode(',', $names)] + ($codes === null ? [] : ['codes' => implode(',', $codes)]);
		$res = self::together(['m' => ['masters-bundle', $query]])['m'];
		if ($res !== null) {
			return $res['data'] ?? [];
		}
		$out = [];
		foreach ($names as $name) {
			$out[$name] = $codes === null ? self::all('masters/' . $name) : self::masterRecords($name, $codes);
		}

		return $out;
	}

	/**
	 * GET employees/{nik}/{type} for many NIKs, $concurrency at a time. NIK => rows. A NIK HRIS does not know (404) gives [].
	 * @throws RuntimeException when HRIS fails for another reason
	 */
	/** GET masters/{name}/{code} for a few codes at once: the records HRIS has (a code it does not know is left out). @throws RuntimeException */
	public static function masterRecords(string $name, array $codes): array
	{
		$codes = array_values(array_unique(array_map('strval', $codes)));
		$responses = Http::pool(fn (Pool $pool) => array_map(
			fn ($code) => self::client($pool->as($code))->get('masters/' . $name . '/' . rawurlencode($code)), $codes));
		$out = [];
		foreach ($codes as $code) {
			$res = $responses[$code] ?? null;
			if ($res instanceof \Throwable || $res === null) {
				throw new RuntimeException('HRIS is not reachable.');
			}
			if ($res->status() === 404) {
				continue;
			}
			if (!$res->successful()) {
				throw new RuntimeException('HRIS answered ' . $res->status() . ' for masters/' . $name . '.');
			}
			$out[] = $res->json('data');
		}

		return $out;
	}

	public static function details(array $niks, string $type, int $concurrency = 10): array
	{
		$out = [];
		foreach (array_chunk(array_values($niks), $concurrency) as $chunk) {
			$responses = Http::pool(fn (Pool $pool) => array_map(
				fn ($nik) => self::client($pool->as((string) $nik))->get('employees/' . rawurlencode((string) $nik) . '/' . $type),
				$chunk
			));
			foreach ($chunk as $nik) {
				$res = $responses[(string) $nik] ?? null;
				if ($res instanceof \Throwable || $res === null) {
					throw new RuntimeException('HRIS is not reachable.');
				}
				if ($res->status() === 404) {
					$out[(string) $nik] = [];
					continue;
				}
				if (!$res->successful()) {
					throw new RuntimeException('HRIS answered ' . $res->status() . ' for employees/' . $type . '.');
				}
				$out[(string) $nik] = $res->json('data') ?? [];
			}
		}

		return $out;
	}

	private static function client($request = null)
	{
		$url = (string) config('services.hris_api_v1.url');
		$key = (string) config('services.hris_api_v1.key');
		if ($url === '' || $key === '') {
			throw new RuntimeException('HRIS_API_V1_URL / HRIS_API_V1_KEY is not set.');
		}

		return ($request ?? Http::getFacadeRoot())->baseUrl($url)
			->withHeaders(['X-Service-Key' => $key, 'User-Agent' => 'api-employee-self-service'])
			->acceptJson()->timeout(15);
	}
}
