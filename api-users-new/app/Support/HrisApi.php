<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * full-api: employee and master data come from the HRIS API v1 (hris-backend docs/KONTRAK-API-FULL-API.md), not from
 * hr_master_2026 / hr_transaksi_2026. One key for this application (X-Service-Key, env HRIS_API_V1_KEY).
 * Masters are cached 5 minutes (the API sends Cache-Control: max-age=300).
 */
class HrisApi
{
	/** One employee, or null when HRIS does not know the NIK. @throws RuntimeException when HRIS cannot answer */
	public static function employee(string $nik): ?array
	{
		return self::get('employees/' . rawurlencode($nik), [], true)['data'] ?? null;
	}

	/** Login status: {employee_no, active, termination_date, can_login}, or null when HRIS does not know the NIK. */
	public static function status(string $nik): ?array
	{
		return self::get('employees/' . rawurlencode($nik) . '/status', [], true)['data'] ?? null;
	}

	/** NIK => full name for many NIKs (batches of 500). Unknown NIKs are left out. */
	public static function names(array $niks): array
	{
		$out = [];
		foreach (array_chunk(array_values(array_unique(array_filter(array_map('strval', $niks), 'strlen'))), 500) as $chunk) {
			foreach (self::post('employees/batch', ['employee_no' => $chunk])['data'] ?? [] as $e) {
				$out[(string) $e['employee_no']] = (string) $e['full_name'];
			}
		}

		return $out;
	}

	/** NIKs of every employee (active or not) whose NIK or name contains $text. */
	public static function searchNiks(string $text): array
	{
		$niks = [];
		for ($page = 1; $page <= 20; $page++) {
			$res = self::get('employees', ['q' => $text, 'status' => 'all', 'page' => $page, 'per_page' => 500]);
			foreach ($res['data'] ?? [] as $e) {
				$niks[] = (string) $e['employee_no'];
			}
			if ($page * 500 >= (int) ($res['meta']['total'] ?? 0)) {
				break;
			}
		}

		return $niks;
	}

	/** One master record {code, name, attributes, ...}, or null. Cached 5 minutes. */
	public static function master(string $name, ?string $code): ?array
	{
		if ($code === null || $code === '') {
			return null;
		}

		return Cache::remember("hris_api_master:$name:$code", 300, fn () => self::get('masters/' . $name . '/' . rawurlencode($code), [], true)['data'] ?? null);
	}

	private static function client()
	{
		$url = rtrim((string) config('services.hris_api_v1.url'), '/');
		$key = (string) config('services.hris_api_v1.key');
		if ($url === '' || $key === '') {
			throw new RuntimeException('HRIS_API_V1_URL / HRIS_API_V1_KEY is not set.');
		}

		return Http::baseUrl($url)->withHeaders(['X-Service-Key' => $key, 'User-Agent' => 'api-users-new'])->acceptJson()->timeout(15);
	}

	private static function get(string $path, array $query = [], bool $nullOn404 = false): array
	{
		return self::answer(fn () => self::client()->get($path, $query), $path, $nullOn404);
	}

	private static function post(string $path, array $body): array
	{
		return self::answer(fn () => self::client()->post($path, $body), $path, false);
	}

	private static function answer(callable $call, string $path, bool $nullOn404): array
	{
		try {
			$res = $call();
		} catch (\Throwable $e) {
			Log::error('HRIS API v1 unreachable: ' . $e::class);
			throw new RuntimeException('HRIS is not reachable.');
		}
		if ($nullOn404 && $res->status() === 404) {
			return [];
		}
		if (!$res->successful()) {
			// the path may hold a NIK: log only the status and the first part of the path
			Log::error('HRIS API v1 answered ' . $res->status() . ' for ' . strtok($path, '/'));
			throw new RuntimeException('HRIS answered ' . $res->status() . '.');
		}

		return $res->json() ?? [];
	}
}
