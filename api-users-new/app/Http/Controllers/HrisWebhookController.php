<?php

namespace App\Http\Controllers;

use App\Mail\ESSEmail;
use App\Models\User;
use App\Support\HrisApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * full-api: webhook of the HRIS API v1 (hris-backend docs/KONTRAK-API-FULL-API.md part 6). No token: the body is signed with
 * the secret HRIS gave api-users-new (header X-HRIS-Signature: sha256=<HMAC of the body>, env HRIS_WEBHOOK_SECRET).
 *  - employee.created: a New Employee was posted. The login is made with a random password (must be changed at the first
 *    login), emailed to the office email (else the personal email) of the employee (the user, 11-12-2026). An employee who
 *    already has a login is left alone. When the email cannot be sent the login is not kept and HRIS sends the event again.
 *  - employee.deactivated: every token of the NIK is taken back (ess_mobile tokens never expire). The next login is refused
 *    by GET employees/{nik}/status, as before.
 *  - employee.reactivated: nothing to do here (the login asks HRIS for the status).
 * The same delivery twice does nothing the second time. Answers plain JSON: HRIS reads the status code (non-2xx = send again).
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
		$no = trim((string) ($event['data']['employee_no'] ?? ''));
		$answer = match ($event['event'] ?? '') {
			'employee.created' => $no === '' ? null : $this->created($no),
			'employee.deactivated' => $no === '' ? null : $this->deactivated($no),
			default => null,
		};
		if ($answer !== null && $answer->getStatusCode() >= 300) {
			Cache::forget('hris-webhook:' . $id);
		}

		return $answer ?? response()->json(['ok' => true]);
	}

	private function created(string $nik)
	{
		if (User::where('nik', $nik)->exists()) {
			return response()->json(['ok' => true, 'login' => 'exists']);
		}
		try {
			$employee = HrisApi::employee($nik);
		} catch (\RuntimeException $e) {
			return response()->json(['message' => 'Try again later'], 503);
		}
		if (!$employee) {
			Log::warning('HRIS webhook employee.created: HRIS does not know the employee');

			return response()->json(['ok' => true, 'login' => 'unknown employee']);
		}

		$address = ($employee['office_email'] ?? null) ?: ($employee['personal_email'] ?? null);
		$password = Str::random();
		$user = new User();
		$user->nik = $nik;
		$user->password = Crypt::encryptString($password);
		$user->is_ess_mobile = 1;
		$user->is_hris_web = 0;
		$user->aktif = 1;
		$user->is_password_changed = 0; // the emailed password must be changed at the first login
		$user->created_by = 'HRIS';
		$user->updated_by = 'HRIS';
		$user->save();

		if (!$address) {
			// kept: HR gives the password with the admin reset once an email is filled in
			Log::warning('HRIS webhook employee.created: login made without email, HR must reset the password');

			return response()->json(['ok' => true, 'login' => 'created, no email']);
		}
		try {
			Mail::to($address)->send(new ESSEmail(
				body: 'Your Employee Self Service account has been created. Please change the password after logging in.',
				subjectLine: 'Employee Self Service Account',
				recipientName: $employee['full_name'] ?? null,
				details: ['NIK' => $nik, 'Username' => $nik, 'Email' => $address, 'Temporary Password' => $password],
			));
		} catch (\Throwable $e) {
			Log::error('HRIS webhook employee.created: the account email could not be sent: ' . $e->getMessage());
			// the employee never got the password: no login, HRIS sends the event again later
			$user->delete();

			return response()->json(['message' => 'Try again later'], 503);
		}

		return response()->json(['ok' => true, 'login' => 'created']);
	}

	private function deactivated(string $nik)
	{
		$ids = DB::table('personal_access_token')->where('nik', $nik)->pluck('id')->all();
		if ($ids) {
			DB::transaction(function () use ($ids) {
				DB::table('personal_access_token_details')->whereIn('personal_access_token_id', $ids)->delete();
				DB::table('personal_access_token')->whereIn('id', $ids)->delete();
			});
		}

		return response()->json(['ok' => true, 'tokens_revoked' => count($ids)]);
	}
}
