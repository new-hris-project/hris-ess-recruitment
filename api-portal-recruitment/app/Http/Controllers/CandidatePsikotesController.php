<?php

namespace App\Http\Controllers;

use App\Enums\RecruitmentStep;
use App\Jobs\SendPsikotesInvitation;
use App\Models\TrnCandidateModel;
use App\Models\TrnCandidatePsikotesModel;
use App\Models\TrnPsikotesRetestRequestModel;
use App\Support\AfterResponse;
use App\Support\CandidatePsikotes;
use App\Support\PsikotesApi;
use App\Support\PsikotesAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The psikotes of a recruitment candidate, without a batch (the user's calls, 2026-10-28 / 29). The psikotes account is the person's
 * (by email): one password, many attempts. HR picks the tests and the schedule and a new attempt starts (the first psikotes, a
 * retest, or a new psikotes for another PTK), or HR uses the email's latest finished attempt from another PTK / batch. The
 * candidate takes the tests on the psikotes site (api-psikotes saves to the latest attempt). Old attempts stay as history.
 * full-api (12-12-2026): the accounts and attempts are read and written through api-psikotes (PsikotesApi), not its database.
 */
class CandidatePsikotesController extends BaseController
{
	/**
	 * GET /candidates/{kode}/psikotes/account — {account: null | {email, login_chances, login_at, created_at}, attempt: the one the
	 * step uses | null, latest: the email's latest attempt when the step does not use it | null, attempts_count}
	 */
	public function show(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue(['data' => $this->state($candidate)]);
	}

	private function state(TrnCandidateModel $candidate): array
	{
		$state = PsikotesApi::account($candidate->email);
		$account = $state['account'];
		$attempt = CandidatePsikotes::attempt($candidate);
		$latest = $state['latest'];

		return [
			'account' => $account ? [
				'email' => $account->email,
				'login_chances' => (int) $account->login_chances,
				'login_at' => $account->login_at?->format('Y-m-d H:i:s'),
				'created_at' => $account->created_at?->format('Y-m-d H:i:s'),
			] : null,
			'attempt' => CandidatePsikotes::presentOne($attempt, $candidate, $attempt),
			'latest' => $latest && $latest->id !== $attempt?->id ? CandidatePsikotes::presentOne($latest, $candidate, $attempt) : null,
			'attempts_count' => $state['attempts_count'],
			// the latest retest request (UAT 2026-11-30): pending = waiting for the Recruitment Asst. Manager / Manager
			'retest_request' => TrnPsikotesRetestRequestModel::where('kode_candidate', $candidate->kode)->orderByDesc('id')->first()?->present(),
		];
	}

	/** GET /candidates/{kode}/psikotes/history — {attempts: every attempt of the email, newest first} */
	public function history(TrnCandidateModel $candidate)
	{
		$attempts = collect(PsikotesApi::attempts($candidate->email));

		return $this->jsonTrue(['data' => ['attempts' => CandidatePsikotes::present($attempts, $candidate, CandidatePsikotes::attempt($candidate))]]);
	}

	private function rules(bool $create): array
	{
		return [
			'tests' => [$create ? 'required' : 'prohibited', 'array', 'min:1'],
			'tests.*' => ['distinct', Rule::in(self::TESTS)],
			'tanggal_awal' => ['required', 'date_format:Y-m-d H:i:s'],
			// a test window that has already ended cannot be taken (QA B38, the user 11-12-2026); a start already passed is fine
			'tanggal_akhir' => ['required', 'date_format:Y-m-d H:i:s', 'after:tanggal_awal',
				function (string $attribute, mixed $value, \Closure $fail): void {
					if (is_string($value) && strtotime($value) !== false && \Illuminate\Support\Carbon::parse($value)->lte(now())) $fail('The test end has already passed: pick a time in the future.');
				}],
		];
	}

	/** The tests a psikotes can give (api-psikotes PesertaPsikotesModel::TESTS). */
	private const TESTS = ['cfit', 'papi', 'kraeplin', 'ist_ra', 'ist_zr'];

	private const MESSAGES = [
		'tests.required' => 'Pick at least one test.',
		'tests.min' => 'Pick at least one test.',
		'tanggal_awal.required' => 'The test start is required.',
		'tanggal_akhir.required' => 'The test end is required.',
		'tanggal_akhir.after' => 'The test end must be after the start.',
	];

	/** Why the candidate's psikotes cannot change now. */
	private function locked(TrnCandidateModel $candidate)
	{
		if (!$candidate->isInProcess()) return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} cannot change the psikotes.", 409);
		if ($response = $this->stepNotOpen($candidate, RecruitmentStep::Psychotest)) return $response;
		$row = $candidate->steps()->where('tahapan', RecruitmentStep::Psychotest->value)->first();
		if ($row?->hasil !== null) return $this->jsonFalse("The psychotest has already been decided ({$row->hasil->value}).", 409);

		return null;
	}

	/** The attempt the step uses, when it is this candidate's own and the email's latest (the one the candidate can still take). */
	private function ownLatest(TrnCandidateModel $candidate)
	{
		$attempt = CandidatePsikotes::attempt($candidate);
		if (!$attempt) return $this->jsonFalse('This candidate has no psikotes yet.', 404);
		if (!CandidatePsikotes::own($attempt, $candidate)) {
			return $this->jsonFalse('This candidate uses the psikotes result of another PTK / batch. Start a new psikotes to change it.', 409);
		}
		if (!$attempt->isLatest()) {
			return $this->jsonFalse('The email has a newer psikotes attempt elsewhere; this one can no longer be taken.', 409);
		}

		return $attempt;
	}

	/** The own latest attempt while the candidate still has a test to take (schedule, invitation and login are moot after that). */
	private function ownRunning(TrnCandidateModel $candidate)
	{
		$attempt = $this->ownLatest($candidate);
		if ($attempt instanceof PsikotesAttempt && $attempt->complete()) {
			return $this->jsonFalse("The candidate has done every test of attempt {$attempt->ke}: its schedule, invitation and login can no longer change.", 409);
		}

		return $attempt;
	}

	/**
	 * POST /candidates/{kode}/psikotes {tests: [cfit|papi|kraeplin|ist_ra|ist_zr], tanggal_awal, tanggal_akhir, catatan?} — starts a
	 * new attempt for this candidate: the first psikotes of the email (makes the account, generated password), or a new psikotes
	 * instead of an older result of another PTK / batch. A RETEST (the step already has an attempt) is only requested here, with
	 * `catatan` (required, 5-1000): it waits for the Recruitment Asst. Manager / Manager (POST .../psikotes/retest/approve|reject,
	 * UAT 2026-11-30), who starts it. The account keeps its password; its login is reset. Emails the invitation. 409 while the
	 * email's latest attempt is still running, or while a retest request waits.
	 */
	public function store(Request $request, TrnCandidateModel $candidate)
	{
		if ($response = $this->locked($candidate)) return $response;
		$retest = CandidatePsikotes::attempt($candidate) !== null;
		$data = $request->validate([...$this->rules(true),
			'catatan' => [$retest ? 'required' : 'nullable', 'string', 'min:5', 'max:1000']],
			[...self::MESSAGES, 'catatan.required' => 'Write why the candidate takes the psikotes again.']);
		if (!$candidate->email) return $this->jsonFalse('The candidate has no email; psikotes logs in by email.', 422);

		$account = CandidatePsikotes::account($candidate);
		if ($account && ($reason = CandidatePsikotes::blockedByRunning($account, $candidate))) return $this->jsonFalse($reason, 409);

		$nik = $this->nik($request);
		if ($retest) {
			if (TrnPsikotesRetestRequestModel::pendingFor($candidate->kode)) {
				return $this->jsonFalse('A retest request of this candidate already waits for the recruitment manager.', 409);
			}
			TrnPsikotesRetestRequestModel::create([
				'kode_candidate' => $candidate->kode, 'kode_talent_request' => $candidate->kode_talent_request,
				'tests' => array_values($data['tests']), 'tanggal_awal' => $data['tanggal_awal'], 'tanggal_akhir' => $data['tanggal_akhir'],
				'catatan' => trim($data['catatan']), 'status' => TrnPsikotesRetestRequestModel::PENDING, 'requested_by' => $nik,
			]);
			$candidate->refreshStage();

			return $this->jsonTrue(['data' => $this->state($candidate), 'message' => 'The retest request waits for the Recruitment Asst. Manager / Manager.']);
		}

		$sesi = $this->startAttempt($candidate, $data, $nik);

		return $this->jsonTrue([
			'data' => $this->state($candidate),
			'message' => $sesi->ke > 1
				? "Psikotes attempt {$sesi->ke} was created and the invitation is being emailed to {$candidate->email} (same password)."
				: "The psikotes account was created and the invitation is being emailed to {$candidate->email}.",
		]);
	}

	/**
	 * POST /candidates/{kode}/psikotes/retest/{keputusan} (approve|reject) {catatan? | alasan} — the Recruitment Asst. Manager /
	 * Manager decides the pending retest request (key recruitment_process.approve_retest, UAT 2026-11-30). Approve starts the attempt
	 * with the requested tests and schedule (an end already past is refused: reject and let the recruiter request again) and invites
	 * the candidate; reject (reason 5-1000) closes it. 409 when nothing waits, the step is locked or the email's attempt still runs.
	 */
	public function decideRetest(Request $request, TrnCandidateModel $candidate, string $keputusan)
	{
		$approve = $keputusan === 'approve';
		$data = $request->validate($approve
			? ['catatan' => ['nullable', 'string', 'max:1000']]
			: ['alasan' => ['required', 'string', 'min:5', 'max:1000']]);
		$note = trim((string) ($data['catatan'] ?? $data['alasan'] ?? '')) ?: null;
		$nik = $this->nik($request);

		$request_ = TrnPsikotesRetestRequestModel::pendingFor($candidate->kode);
		if (!$request_) return $this->jsonFalse('No retest request of this candidate waits for a decision.', 409);

		if (!$approve) {
			$request_->update(['status' => TrnPsikotesRetestRequestModel::REJECTED, 'decided_by' => $nik, 'decided_at' => now(resolve('app_timezone')), 'decided_catatan' => $note]);
			$candidate->refreshStage();

			return $this->jsonTrue(['data' => $this->state($candidate), 'message' => 'The retest request was rejected.']);
		}

		if ($response = $this->locked($candidate)) return $response;
		if (!$candidate->email) return $this->jsonFalse('The candidate has no email; psikotes logs in by email.', 422);
		if ($request_->tanggal_akhir && $request_->tanggal_akhir->isPast()) {
			return $this->jsonFalse('The requested test window has already ended: reject it and let the recruiter request a new schedule.', 409);
		}
		$account = CandidatePsikotes::account($candidate);
		if ($account && ($reason = CandidatePsikotes::blockedByRunning($account, $candidate))) return $this->jsonFalse($reason, 409);

		$sesi = $this->startAttempt($candidate, [
			'tests' => $request_->tests,
			'tanggal_awal' => $request_->tanggal_awal->format('Y-m-d H:i:s'),
			'tanggal_akhir' => $request_->tanggal_akhir->format('Y-m-d H:i:s'),
		], $nik);
		$request_->update(['status' => TrnPsikotesRetestRequestModel::APPROVED, 'decided_by' => $nik, 'decided_at' => now(resolve('app_timezone')),
			'decided_catatan' => $note, 'id_sesi' => $sesi->id]);

		return $this->jsonTrue(['data' => $this->state($candidate),
			'message' => "Retest approved: psikotes attempt {$sesi->ke} was created and the invitation is being emailed to {$candidate->email}."]);
	}

	/** Creates the attempt (and the account the first time), the step uses it, and the invitation is queued. */
	private function startAttempt(TrnCandidateModel $candidate, array $data, ?string $nik): PsikotesAttempt
	{
		// the account (the first time) and the attempt in api-psikotes, then the step uses it; when the step cannot be saved the
		// attempt, which has no answers yet, is removed again (the two databases cannot share one transaction)
		$sesi = new PsikotesAttempt(PsikotesApi::data('POST', 'attempts', [
			'email' => $candidate->email, 'nama_lengkap' => $candidate->fullName(), 'kode_candidate' => $candidate->kode,
			'kode_ptk' => $candidate->kode_talent_request, 'tests' => array_values($data['tests']),
			'tanggal_awal' => $data['tanggal_awal'], 'tanggal_akhir' => $data['tanggal_akhir'], 'created_by' => $nik,
		]));
		PsikotesApi::forget($candidate->email);
		try {
			DB::transaction(fn() => CandidatePsikotes::choose($candidate, $sesi, $nik));
		} catch (\Throwable $e) {
			try {
				PsikotesApi::call('DELETE', 'attempts/' . $sesi->id);
			} catch (\Throwable) {
			}
			throw $e;
		}
		$candidate->refreshStage();

		SendPsikotesInvitation::dispatch($candidate->email);
		AfterResponse::workQueue();

		return $sesi;
	}

	/**
	 * POST /candidates/{kode}/psikotes/use {id_sesi} — the step uses the email's latest attempt from another PTK / batch. Only the
	 * latest attempt, and only once every test of it is done (an older result is history, to view only).
	 */
	public function useResult(Request $request, TrnCandidateModel $candidate)
	{
		if ($response = $this->locked($candidate)) return $response;
		$data = $request->validate(['id_sesi' => ['required', 'integer']]);
		$account = CandidatePsikotes::account($candidate);
		$sesi = $account ? PsikotesApi::attempt($data['id_sesi'], $account->id) : null;
		if (!$sesi) return $this->jsonFalse('Psikotes attempt not found for this email.', 404);
		if (!$sesi->isLatest()) return $this->jsonFalse('Only the latest psikotes result can be used.', 409);
		if (!$sesi->complete()) return $this->jsonFalse('Only a psikotes result with every test done can be used.', 409);

		CandidatePsikotes::choose($candidate, $sesi, $this->nik($request));
		$candidate->refreshStage();

		return $this->jsonTrue(['data' => $this->state($candidate), 'message' => "This candidate now uses psikotes attempt {$sesi->ke}."]);
	}

	/**
	 * DELETE /candidates/{kode}/psikotes/attempt — cancels the candidate's own latest attempt (a retest, a new psikotes, or the first
	 * one) while it has no answers: the attempt is removed, the step goes back to the attempt it used before (none for the first
	 * psikotes), and an open psikotes login ends. 409 once the candidate answered a test (the answers stay as history).
	 */
	public function cancel(Request $request, TrnCandidateModel $candidate)
	{
		if ($response = $this->locked($candidate)) return $response;
		$attempt = $this->ownLatest($candidate);
		if (!$attempt instanceof PsikotesAttempt) return $attempt;
		if ($attempt->answeredAt()) {
			return $this->jsonFalse("The candidate already answered tests in attempt {$attempt->ke}, so it stays as history. End it earlier with Edit Schedule instead.", 409);
		}

		$nik = $this->nik($request);
		$row = TrnCandidatePsikotesModel::find($candidate->kode);
		// the attempt used before; made before that was kept: the candidate's own attempt before this one
		$previous = ($row?->id_sesi_sebelumnya ? PsikotesApi::attempt($row->id_sesi_sebelumnya) : null)
			?? collect(PsikotesApi::attempts($attempt->peserta->email))
				->filter(fn(PsikotesAttempt $a) => $a->id_peserta === $attempt->id_peserta && $a->kode_candidate === $candidate->kode && $a->ke < $attempt->ke)
				->sortByDesc('ke')->first();
		// api-psikotes removes the attempt and ends an open psikotes login (409 when answers came in meanwhile)
		[$status, $json] = PsikotesApi::call('DELETE', 'attempts/' . $attempt->id);
		if ($status === 409) {
			return $this->jsonFalse("The candidate already answered tests in attempt {$attempt->ke}, so it stays as history. End it earlier with Edit Schedule instead.", 409);
		}
		if ($status !== 200) return $this->jsonFalse((string) ($json['message'] ?? 'The psikotes attempt could not be cancelled.'), $status);
		PsikotesApi::forget($candidate->email);
		DB::transaction(function () use ($candidate, $row, $previous, $nik) {
			if ($previous) {
				$row->update([
					'id_sesi' => $previous->id, 'id_sesi_sebelumnya' => null,
					'digunakan_ulang' => !CandidatePsikotes::own($previous, $candidate), 'updated_by' => $nik,
				]);
			} else {
				$row?->delete();
			}
		});
		$candidate->refreshStage();

		return $this->jsonTrue(['data' => $this->state($candidate), 'message' => "Psikotes attempt {$attempt->ke} was cancelled."]);
	}

	/** PATCH /candidates/{kode}/psikotes {tanggal_awal, tanggal_akhir} — moves the schedule of the candidate's own latest attempt; 409 once every test is done. */
	public function update(Request $request, TrnCandidateModel $candidate)
	{
		if ($response = $this->locked($candidate)) return $response;
		$attempt = $this->ownRunning($candidate);
		if (!$attempt instanceof PsikotesAttempt) return $attempt;
		$data = $request->validate($this->rules(false), self::MESSAGES);

		PsikotesApi::data('PATCH', 'attempts/' . $attempt->id, $data);
		PsikotesApi::forget($candidate->email);

		return $this->jsonTrue(['data' => $this->state($candidate), 'message' => 'The psikotes schedule was updated.']);
	}

	/** POST /candidates/{kode}/psikotes/invitation — emails the invitation (link + password) of the own latest attempt again. */
	public function invitation(TrnCandidateModel $candidate)
	{
		$attempt = $this->ownRunning($candidate);
		if (!$attempt instanceof PsikotesAttempt) return $attempt;

		SendPsikotesInvitation::dispatch($candidate->email);
		AfterResponse::workQueue();

		return $this->jsonTrue("The invitation is being emailed to {$candidate->email}.");
	}

	/** POST /candidates/{kode}/psikotes/reset-login — the candidate can log in again (3 chances, the old session ends). */
	public function resetLogin(TrnCandidateModel $candidate)
	{
		$attempt = $this->ownRunning($candidate);
		if (!$attempt instanceof PsikotesAttempt) return $attempt;

		PsikotesApi::data('POST', 'account/reset-login', ['email' => $attempt->peserta->email]);
		PsikotesApi::forget($candidate->email);

		return $this->jsonTrue(['data' => $this->state($candidate), 'message' => 'The psikotes login was reset.']);
	}

	/** Test choice key => the test type of PsikotesScoreController::getTestScore (IST-RA and IST-ZR share IST). */
	private const SCORE_TYPES = ['cfit' => 'CFIT', 'papi' => 'PAPI', 'kraeplin' => 'KPL', 'ist_ra' => 'IST', 'ist_zr' => 'IST'];

	/** ?attempt= (any attempt of the email, for the history), else the attempt the step uses. */
	private function attemptFor(Request $request, TrnCandidateModel $candidate)
	{
		$account = CandidatePsikotes::account($candidate);
		$id = $request->query('attempt');
		$sesi = $id && $account
			? PsikotesApi::attempt($id, $account->id)
			: CandidatePsikotes::attempt($candidate);

		return $sesi ?? $this->jsonFalse('This candidate has no psikotes yet.', 404);
	}

	/**
	 * GET /candidates/{kode}/psikotes/scores/{test}?attempt= (cfit|papi|kraeplin|ist_ra|ist_zr) — the scored result of one test of the
	 * attempt, as GET /psikotes/candidates/{email}/scores/{type} answers it.
	 */
	public function score(Request $request, TrnCandidateModel $candidate, string $test)
	{
		$type = self::SCORE_TYPES[$test] ?? null;
		if (!$type) return $this->jsonFalse('Unknown psikotes test.', 404);
		$sesi = $this->attemptFor($request, $candidate);
		if (!$sesi instanceof PsikotesAttempt) return $sesi;

		return app(PsikotesScoreController::class)->getTestScore($sesi->peserta->email, $type, $sesi->id);
	}

	/** GET /candidates/{kode}/psikotes/images?attempt= — the camera photos taken during the tests of the attempt. */
	public function images(Request $request, TrnCandidateModel $candidate)
	{
		$sesi = $this->attemptFor($request, $candidate);
		if (!$sesi instanceof PsikotesAttempt) return $sesi;

		return app(PsikotesScoreController::class)->getTestImage($sesi->peserta->email, $sesi->id);
	}
}
