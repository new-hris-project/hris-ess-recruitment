<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * full-api: webhook of the HRIS API v1 (hris-backend docs/KONTRAK-API-FULL-API.md part 6). No employee token: the body is
 * signed with the secret HRIS gave api-ess (header X-HRIS-Signature: sha256=<HMAC of the body>, env HRIS_WEBHOOK_SECRET).
 * full-api, option 2: api-ess keeps no HRIS copy and no cache (HRIS data is asked at the time of each request, app/Hris/HrisLive),
 * so no event needs work here any more; the receiver stays so HRIS deliveries are acknowledged. The same delivery twice
 * does nothing the second time.
 * Answers plain JSON (never jsonTrue/jsonFalse: HRIS reads the status code).
 */
class HrisWebhookController extends Controller
{
	public function receive(Request $request)
	{
		$secret = (string) config('services.hris_api_v1.webhook_secret');
		$body = $request->getContent();
		$sign = (string) $request->header('X-HRIS-Signature', '');
		if ($secret === '' || !hash_equals('sha256=' . hash_hmac('sha256', $body, $secret), $sign)) {
			return response()->json(['message' => 'Not found'], 404);
		}
		$event = json_decode($body, true) ?: [];
		$id = (string) ($event['id'] ?? $request->header('X-HRIS-Delivery', ''));
		if ($id !== '' && !Cache::add('hris-webhook:' . $id, 1, now()->addDays(2))) {
			return response()->json(['ok' => true, 'duplicate' => true]);
		}
		return response()->json(['ok' => true]);
	}
}
