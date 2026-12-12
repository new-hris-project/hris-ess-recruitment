<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ForwardsPsikotes;
use App\Http\Requests\BatchPsikotesRequest;
use App\Jobs\SendPsikotesInvitation;
use App\Support\AfterResponse;
use Illuminate\Http\Request;

/**
 * Psikotes batches. full-api (12-12-2026): the batches, participants and answers are in api-psikotes (it owns the psikotes database);
 * the portal validates and forwards, and still sends the invitation emails (SendPsikotesInvitation).
 */
class PsikotesController extends BaseController
{
	use ForwardsPsikotes;

	/** POST /psikotes/batches: creates the batch and registers each email as its participant (an email can be in one batch only). */
	public function batchPsikotest(BatchPsikotesRequest $request)
	{
		return $this->forwardPsikotes('POST', 'batches', ['email' => array_values((array) $request->validated('email')), 'attributes' => $request->batchAttributes()]);
	}

	/**
	 * PATCH /psikotes/batches/{batch}: changes the fields sent (a missing or null field keeps its value) and registers the emails
	 * that have no psikotes account yet; emails that already have one, in this batch or another, are skipped.
	 */
	public function updateBatch(Request $request, $id)
	{
		return $this->forwardPsikotes('PATCH', 'batches/' . rawurlencode((string) $id), $request->all());
	}

	/** GET /psikotes/batches?text=&limit=&page=: the batches, newest first. */
	public function getAllBatchPsikotest(Request $request)
	{
		return $this->forwardPsikotes('GET', 'batches', $request->only(['text', 'limit', 'page']));
	}

	/** GET /psikotes/batches/{batch}: the batch and each participant's tests and status. */
	public function getPesertaByBatch($id)
	{
		return $this->forwardPsikotes('GET', 'batches/' . rawurlencode((string) $id));
	}

	/**
	 * POST /psikotes/invitations {email[]}: queues the psikotes invitation with their login for each participant (any batch;
	 * SendPsikotesInvitation, spec 2026-10-26-email-queue-design.md). An email without a psikotes account, a password that can't be
	 * decrypted or a send that failed every try is logged and skipped; the answer is the same.
	 */
	public function sendEmailPsikotest(Request $request)
	{
		foreach ((array)$request->input('email', []) as $email) {
			SendPsikotesInvitation::dispatch((string)$email);
		}
		AfterResponse::workQueue();

		return $this->jsonTrue(['message' => 'The invitations are being sent.']);
	}
}
