<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * full-api (12-12-2026): api-psikotes owns the psikotes database; the portal no longer reads it. Its internal routes
 * (api/internal/portal/*, X-Internal-Key = INTERNAL_API_KEY, PSIKOTES_API_URL) answer plain JSON in the portal's own shape
 * ({success, message?, data?}), and the portal sends that on to its client with jsonTrue / jsonFalse as before.
 */
class PsikotesApi
{
	/** One call: [status, body]. @throws RuntimeException when api-psikotes cannot be reached or answers no JSON */
	public static function call(string $method, string $path, array $data = []): array
	{
		$url = (string) config('recruitment.psikotes_api_url');
		if ($url === '' || (string) config('recruitment.internal_api_key') === '') {
			throw new RuntimeException('The psikotes service is not set up (PSIKOTES_API_URL, INTERNAL_API_KEY).');
		}
		try {
			$http = Http::timeout(120)->acceptJson()->withHeaders(['X-Internal-Key' => (string) config('recruitment.internal_api_key')]);
			$full = $url . '/internal/portal/' . ltrim($path, '/');
			$res = match ($method) {
				'GET' => $http->get($full, $data),
				'DELETE' => $http->delete($full, $data),
				'PATCH' => $http->asJson()->patch($full, $data),
				default => $http->asJson()->post($full, $data),
			};
		} catch (\Throwable $e) {
			Log::error('api-psikotes unreachable: ' . $e::class);
			throw new RuntimeException('The psikotes service is not available, please try again later');
		}
		$json = $res->json();
		if (!is_array($json) || $res->status() >= 500) {
			Log::error('api-psikotes answered ' . $res->status() . ' for ' . strtok($path, '/?'));
			throw new RuntimeException('The psikotes service is not available, please try again later');
		}

		return [$res->status(), $json];
	}

	/** The data of a call that must succeed. @throws RuntimeException */
	public static function data(string $method, string $path, array $data = [])
	{
		[$status, $json] = self::call($method, $path, $data);
		if ($status !== 200 || empty($json['success'])) {
			throw new RuntimeException((string) ($json['message'] ?? 'The psikotes service refused the request.'));
		}

		return $json['data'] ?? null;
	}

	/** {account: PsikotesAccount|null, latest: PsikotesAttempt|null, attempts_count} of an email, once per request. */
	public static function account(?string $email): array
	{
		if (!$email) return ['account' => null, 'latest' => null, 'attempts_count' => 0];
		$cache = app()->bound('psikotes_account_cache') ? app('psikotes_account_cache') : new \ArrayObject();
		app()->instance('psikotes_account_cache', $cache);
		if (!isset($cache[$email])) {
			$d = self::data('GET', 'account', ['email' => $email]);
			$cache[$email] = [
				'account' => $d['account'] ? new PsikotesAccount($d['account']) : null,
				'latest' => $d['latest'] ? new PsikotesAttempt($d['latest']) : null,
				'attempts_count' => (int) ($d['attempts_count'] ?? 0),
			];
		}

		return $cache[$email];
	}

	/** After a change: the next account() of the email asks again. */
	public static function forget(?string $email): void
	{
		if ($email && app()->bound('psikotes_account_cache')) unset(app('psikotes_account_cache')[$email]);
	}

	/** One attempt, of the account $idPeserta when given; null when there is none. */
	public static function attempt($id, ?int $idPeserta = null): ?PsikotesAttempt
	{
		if (!$id) return null;
		[$status, $json] = self::call('GET', 'attempts/' . (int) $id, array_filter(['id_peserta' => $idPeserta]));
		if ($status === 404) return null;
		if ($status !== 200 || empty($json['success'])) throw new RuntimeException((string) ($json['message'] ?? 'The psikotes service refused the request.'));

		return new PsikotesAttempt($json['data']);
	}

	/** Every attempt of the email's account, oldest first. @return PsikotesAttempt[] */
	public static function attempts(?string $email): array
	{
		return $email ? array_map(fn($a) => new PsikotesAttempt($a), self::data('GET', 'attempts', ['email' => $email]) ?? []) : [];
	}
}
