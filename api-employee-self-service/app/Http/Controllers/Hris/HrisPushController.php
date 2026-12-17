<?php

namespace App\Http\Controllers\Hris;

use App\Http\Controllers\BaseController;
use App\Models\TrnMedicalModel;
use App\Services\PushNotificationService;
use App\Services\TransactionNotificationService;
use Illuminate\Http\Request;

/**
 * full-api (12-12-2026): a push to the phones of employees, asked by HRIS (Business Trip events of Office Management: booked,
 * issued, canceled...). The devices (personal_access_token_details) and the Firebase credentials belong to the ESS side, so
 * HRIS no longer reads the login database itself: it asks here, server to server (X-Service-Key, hrisOnBehalf:service).
 * The push itself is the same as before (PushNotificationService, same title, body and data). Never fails on one bad device.
 */
class HrisPushController extends BaseController
{
	/** POST hris/push {niks: [..], title, body, data: {context, context_id}} -> {data: {nik: status}} */
	public function push(Request $request)
	{
		$niks = $request->input('niks');
		$title = $request->input('title');
		$body = $request->input('body');
		$data = $request->input('data', []);
		if (!is_array($niks) || count($niks) > 200 || !is_string($title) || trim($title) === '' || !is_string($body) || !is_array($data)) {
			return $this->jsonFalse(['message' => 'niks (at most 200), title, body and data are required']);
		}
		$niks = array_values(array_filter(array_map(fn ($n) => is_scalar($n) ? trim((string) $n) : '', $niks), fn ($n) => $n !== ''));
		$data = array_intersect_key($data, ['context' => 1, 'context_id' => 1]);
		$status = app(PushNotificationService::class)->sendToNiks($niks, mb_substr($title, 0, 150), mb_substr($body, 0, 1000), null, $data);

		return $this->jsonTrue(['data' => array_map(fn ($s) => $s->value, $status)]);
	}

	/**
	 * POST hris/medical_decided {id, event: approved|rejected|revised, by}: HRIS saved the final step of a medical claim, its
	 * employee gets the notification (inbox, push, email). The claim itself must say so: an event that does not match it is refused.
	 */
	public function medical_decided(Request $request)
	{
		$id = $request->input('id');
		$by = $request->input('by');
		$event = $request->input('event');
		if (!is_scalar($id) || !is_scalar($by) || !in_array($event, ['approved', 'rejected', 'revised'], true)) {
			return $this->jsonFalse(['message' => 'id, event (approved, rejected, revised) and by are required']);
		}
		$trn = TrnMedicalModel::where('id', (string) $id)->first();
		$holds = $trn && match ($event) {
			'approved' => isset($trn->approved_hrd_at) && !isset($trn->canceled_at),
			'rejected' => isset($trn->rejected_hrd_at),
			'revised' => !isset($trn->approved_hrd_at) && !isset($trn->rejected_hrd_at) && !isset($trn->canceled_at),
		};
		if (!$holds) {
			return $this->jsonFalse(['message' => 'The claim is not ' . $event]);
		}
		app(TransactionNotificationService::class)->medicalDecided($trn, $event, (string) $by);

		return $this->jsonTrue(['message' => 'OK']);
	}
}
