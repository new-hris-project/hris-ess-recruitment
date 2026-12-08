<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Exit clearance and exit interview of HRIS 3200, for the leaver, the PICs, the direct superior and the HRD PIC. HR posts the
 * termination in HRIS; the tasks live there. This controller forwards the caller's own ess_mobile token to
 * <HRIS_ESS_URL>/offboarding/... (HRIS checks the token itself and takes the NIK from it) and passes HRIS's answer on.
 * - GET  offboarding/tasks: {my_clearance, pic, confirm, my_interview, interview}
 * - POST offboarding/clearance/{id}/submit {version, kegiatan_no, comment}: a PIC submits an activity; it is Done today
 * - POST offboarding/clearance/{id}/confirm {version, completion_date}: the direct superior, when every activity is submitted
 * - POST offboarding/interview/{id}/answers {version, part: employee|hrd, answers}
 */
class ExitClearanceController extends BaseController
{
	public function tasks(Request $request): mixed
	{
		$response = $this->hris($request, 'get', 'offboarding/tasks', []);

		return $this->jsonTrue(['message' => __('domain.ok_565339'), 'data' => $response->json('data') ?? []]);
	}

	public function submit(Request $request, int $id): mixed
	{
		$response = $this->hris($request, 'post', "offboarding/clearance/$id/submit", [
			'version' => (int) $request->input('version'),
			'kegiatan_no' => (int) $request->input('kegiatan_no'),
			'comment' => trim((string) $request->input('comment')),
		]);

		return $this->jsonTrue(['message' => __('domain.exit_clearance_activity_submitted_5e1b7c'), 'data' => $response->json('data') ?? []]);
	}

	public function confirm(Request $request, int $id): mixed
	{
		$response = $this->hris($request, 'post', "offboarding/clearance/$id/confirm", [
			'version' => (int) $request->input('version'),
			'completion_date' => (string) $request->input('completion_date'),
		]);

		return $this->jsonTrue(['message' => __('domain.exit_clearance_completed_9a3d20'), 'data' => $response->json('data') ?? []]);
	}

	public function answers(Request $request, int $id): mixed
	{
		$answers = $request->input('answers');
		$response = $this->hris($request, 'post', "offboarding/interview/$id/answers", [
			'version' => (int) $request->input('version'),
			'part' => (string) $request->input('part'),
			'answers' => is_array($answers) ? $answers : [],
		]);

		return $this->jsonTrue(['message' => __('domain.exit_interview_saved_7c2f04'), 'data' => $response->json('data') ?? []]);
	}

	/** Calls HRIS with the caller's token; answers the caller (and exits) when HRIS is off, down or refuses. */
	private function hris(Request $request, string $method, string $path, array $data): Response
	{
		$url = rtrim((string) config('services.hris_ess.url'), '/');
		if ($url === '') {
			Log::error('Exit clearance: HRIS_ESS_URL is not set.');
			$this->jsonFalse(__('domain.exit_clearance_is_not_available_right_now_e7c4a1'), 503);
		}

		try {
			$client = Http::withToken((string) $request->bearerToken())->withHeaders(['User-Agent' => 'api-employee-self-service'])->acceptJson()->timeout(30);
			$response = $method === 'get' ? $client->get("$url/$path", $data) : $client->post("$url/$path", $data);
		} catch (Throwable $e) {
			Log::error("Exit clearance: HRIS unreachable: {$e->getMessage()}", ['path' => $path]);
			$this->jsonFalse(__('domain.exit_clearance_is_not_available_right_now_e7c4a1'), 503);
		}

		if ($response->successful()) return $response;

		// HRIS refuses with its own message (not your activity, already submitted, changed by someone else, a missing answer)
		$status = $response->status();
		if (in_array($status, [403, 404, 409, 422], true) && is_string($response->json('message'))) {
			$this->jsonFalse(['message' => $response->json('message'), 'data' => array_filter(['code' => $response->json('code'), 'errors' => $response->json('errors')])], $status);
		}

		Log::error("Exit clearance: HRIS answered $status", ['path' => $path, 'body' => mb_substr($response->body(), 0, 500)]);
		$this->jsonFalse(__('domain.exit_clearance_is_not_available_right_now_e7c4a1'), 502);
	}
}
