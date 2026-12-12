<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ForwardsPsikotes;
use App\Models\TrnCandidateModel;
use App\Support\CandidateEmails;
use App\Support\CandidatePsikotes;
use App\Support\PsikotesApi;
use Illuminate\Http\Request;

/**
 * The psikotes scores, report (Excel) and camera photos. full-api (12-12-2026): scored by api-psikotes, which owns the psikotes
 * database and the photos (the same code that ran here before, moved there: api-psikotes Portal\PsikotesScoreController). The portal
 * keeps the candidates: it finds the candidate's email, the attempt and the PTK position, and forwards.
 */
class PsikotesScoreController extends BaseController
{
	use ForwardsPsikotes;

	/** GET /candidates/{candidate}/psikotes?attempt= — the Excel of the CFIT / PAPI answers of the attempt (base64). */
	public function getScore($candidate_id)
	{
		return $this->candidateReport($candidate_id, 'report/excel');
	}

	/** GET /candidates/{candidate}/psikotes/report?attempt= — the scored report (Excel, base64). */
	public function getScoreCheck($candidate_id)
	{
		return $this->candidateReport($candidate_id, 'report/check');
	}

	/** ?attempt= (an attempt of the candidate's email), else the attempt the candidate's Psychotest step uses; and its position. */
	private function candidateReport($candidate_id, string $path)
	{
		$candidate = TrnCandidateModel::find($candidate_id);
		if (!$candidate) {
			$res["message"] = "Kandidat Tidak Ditemukan";
			return $this->jsonFalse($res);
		}
		$attempt = request()->query('attempt') ? PsikotesApi::attempt(request()->query('attempt')) : CandidatePsikotes::attempt($candidate);
		// the position on the report of an attempt without a batch: the PTK position of the attempt's candidate
		$of = $attempt?->kode_candidate ? TrnCandidateModel::find($attempt->kode_candidate) : null;

		return $this->forwardPsikotes('GET', $path, array_filter([
			'email' => $candidate->email, 'attempt' => request()->query('attempt') ?: $attempt?->id,
			'position' => $of ? CandidateEmails::position($of) : null, 'candidate' => $candidate->kode,
		], fn($v) => $v !== null && $v !== ''));
	}

	/** GET /psikotes/candidates/{email}/scores/{type}?attempt= — the scored result of one test (CFIT, PAPI, KPL, IST). */
	public function getTestScore($email, $test_type, $sesiId = null)
	{
		$sesiId = $sesiId ?: request()->query('attempt');
		// the position on the result of an attempt without a batch: the PTK position of the attempt's candidate
		$attempt = $sesiId ? PsikotesApi::attempt($sesiId) : PsikotesApi::account($email)['latest'];
		$of = $attempt?->kode_candidate ? TrnCandidateModel::find($attempt->kode_candidate) : null;

		return $this->forwardPsikotes('GET', 'scores/' . rawurlencode($email) . '/' . rawurlencode($test_type),
			array_filter(['attempt' => $sesiId, 'position' => $of ? CandidateEmails::position($of) : null], fn($v) => $v !== null && $v !== ''));
	}

	/** GET /psikotes/candidates/{email}/images?attempt= — the camera photos of one attempt, by test. */
	public function getTestImage($email, $sesiId = null)
	{
		return $this->forwardPsikotes('GET', 'images/' . rawurlencode($email), array_filter(['attempt' => $sesiId ?: request()->query('attempt')]));
	}

	/** POST /psikotes/scores/search {email[]} — the scores of the latest attempt of each email. */
	public function getTestScoreByEmail(Request $request)
	{
		return $this->forwardPsikotes('POST', 'scores/search', ['email' => (array) $request->input('email', [])]);
	}

	/** POST /psikotes/scores/kpl/search {email[]} — the Kraepelin scores of the latest attempt of each email. */
	public function getTestScoreByEmailKpl(Request $request)
	{
		return $this->forwardPsikotes('POST', 'scores/kpl/search', ['email' => (array) $request->input('email', [])]);
	}
}
