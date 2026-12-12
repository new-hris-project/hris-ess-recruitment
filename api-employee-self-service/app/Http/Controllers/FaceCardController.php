<?php

namespace App\Http\Controllers;

use App\Services\FaceCardService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The Face Card of mobile ESS (the user, 10-12-2026: "mobile ESS follows the Facecard of HRIS, no longer the informance
 * database"). Personal data, education, PA, PDR, job history and job experience; no Assessment, KPI, IDP or Talent
 * Development. Built here from the HRIS API v1 since full-api (12-12-2026); the answers are the ones HRIS gave before.
 *
 * GET face_card?part=employees|job_history|education|experience|pa|pdr|sizes  the rows of everyone the employee may see
 * GET face_card/{nik}                                                          every part of one person
 */
class FaceCardController extends BaseController
{
	public function index(Request $request): void
	{
		$part = (string) $request->query('part', '');
		if ($part === '') {
			$this->jsonFalse('Give part or nik.', 422);
		}
		if (!in_array($part, [...FaceCardService::PARTS, 'sizes'], true)) {
			$this->jsonFalse('The selected part is invalid.', 422);
		}
		$card = $this->card($request);
		$data = $this->answer(function () use ($card, $part) {
			$people = $card->people();
			if ($part === 'sizes') {
				return array_map(fn ($p) => strlen(json_encode($card->rows($p, $people))), array_combine(FaceCardService::PARTS, FaceCardService::PARTS));
			}

			return $card->rows($part, $people);
		});
		$this->jsonTrue(['data' => $data]);
	}

	public function show(Request $request, string $nik): void
	{
		$card = $this->card($request);
		$data = $this->answer(function () use ($card, $nik) {
			$person = $card->person($nik);
			if ($person === null) {
				return null;
			}
			$data = [];
			foreach (FaceCardService::PARTS as $p) {
				$data[$p] = $card->rows($p, [$person]);
			}
			$data['employee'] = $data['employees'][0] ?? null;
			unset($data['employees']);

			return $data;
		});
		if ($data === null) {
			$this->jsonFalse('This employee is not in your team.', 403);
		}
		$this->jsonTrue(['data' => $data]);
	}

	private function card(Request $request): FaceCardService
	{
		$nik = (string) $this->getNik((string) $request->bearerToken());
		if ($nik === '') {
			$this->jsonFalse(__('domain.face_card_not_available'), 401);
		}

		return new FaceCardService($nik);
	}

	/** runs the work; HRIS not reachable or failing → 503 */
	private function answer(callable $work): mixed
	{
		try {
			return $work();
		} catch (RuntimeException) {
			$this->jsonFalse(__('domain.face_card_not_available'), 503);
		}
	}
}
