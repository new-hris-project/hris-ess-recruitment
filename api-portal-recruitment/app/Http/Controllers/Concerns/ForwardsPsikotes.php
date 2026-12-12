<?php

namespace App\Http\Controllers\Concerns;

use App\Support\PsikotesApi;
use RuntimeException;

/**
 * full-api (12-12-2026): a psikotes route of the portal answered by api-psikotes (which owns the psikotes database). Its answer
 * ({success, ...}) goes to the client through the portal's own jsonTrue / jsonFalse, so the shape and the encryption stay as before.
 */
trait ForwardsPsikotes
{
	protected function forwardPsikotes(string $method, string $path, array $data = [])
	{
		try {
			[$status, $json] = PsikotesApi::call($method, $path, $data);
		} catch (RuntimeException $e) {
			return $this->jsonFalse($e->getMessage(), 502);
		}
		$rest = array_diff_key($json, ['success' => true]);
		if (!empty($json['success']) && $status === 200) return $this->jsonTrue($rest);
		if ($status === 422 && isset($json['errors']) && !isset($json['message'])) $rest['message'] = 'The given data was invalid.';

		return $this->jsonFalse($rest, $status === 200 ? 400 : $status);
	}
}
