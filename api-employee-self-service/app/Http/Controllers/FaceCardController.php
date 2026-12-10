<?php

namespace App\Http\Controllers;

use App\Services\FaceCardService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The Face Card of mobile ESS from HRIS (the user, 10-12-2026: "mobile ESS follows the Facecard of HRIS, no longer the
 * informance database"). Personal data, education, PA, PDR, job history and job experience; no Assessment, KPI, IDP or
 * Talent Development.
 *
 * GET face_card?part=employees|job_history|education|experience|pa|pdr  the rows of everyone the employee may see
 * GET face_card/{nik}                                                    every part of one person
 */
class FaceCardController extends BaseController
{
    public function index(Request $request): void
    {
        $this->forward($request, ['part' => (string) $request->query('part', '')]);
    }

    public function show(Request $request, string $nik): void
    {
        $this->forward($request, ['nik' => $nik]);
    }

    private function forward(Request $request, array $query): void
    {
        $token = (string) $request->bearerToken();
        $this->getNik($token);
        try {
            [$status, $body] = (new FaceCardService($token))->get($query);
        } catch (RuntimeException) {
            $this->jsonFalse(__('domain.face_card_not_available'), 503);
        }
        if ($body['success'] !== true) {
            $this->jsonFalse((string) ($body['message'] ?? __('domain.face_card_not_available')), $status >= 400 ? $status : 422);
        }
        $this->jsonTrue(['data' => $body['data'] ?? []]);
    }
}
