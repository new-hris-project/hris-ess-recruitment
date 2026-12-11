<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * full-api: webhook of the HRIS API v1 (hris-backend docs/KONTRAK-API-FULL-API.md part 6). No employee token: the body is
 * signed with the secret HRIS gave api-ess (header X-HRIS-Signature: sha256=<HMAC of the body>, env HRIS_WEBHOOK_SECRET).
 * employee.* fills the HRIS copy for that employee at once; master.changed needs nothing here (the copy takes the masters again
 * every 10 minutes); payslip.published drops the cached "payroll posted" answers of its month (attendance correction lock). The same delivery twice does nothing the second time.
 * Answers plain JSON (never jsonTrue/jsonFalse: HRIS reads the status code).
 */
class HrisWebhookController extends Controller
{
	public const EMPLOYEE_EVENTS = ['employee.changed', 'employee.deactivated', 'employee.reactivated', 'employee.created'];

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
		$no = (string) ($event['data']['employee_no'] ?? '');
		if (in_array($event['event'] ?? '', self::EMPLOYEE_EVENTS, true) && $no !== '') {
			if (Artisan::call('hris:cache-sync', ['--nik' => [$no]]) !== 0) {
				Cache::forget('hris-webhook:' . $id);
				Log::warning('HRIS webhook ' . ($event['event'] ?? '') . ': the HRIS copy could not be filled');

				return response()->json(['message' => 'Try again later'], 503);
			}
		}

		// a payroll was posted or paid: the attendance correction lock of that month is asked from HRIS again at once
		$period = (string) ($event['data']['period'] ?? '');
		if (($event['event'] ?? '') === 'payslip.published' && preg_match('/^\d{4}-\d{2}$/', $period)) {
			\App\Models\TrnGajiFinalModel::postedVersionUp($period);
		}

		return response()->json(['ok' => true]);
	}
}
