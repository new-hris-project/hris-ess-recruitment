<?php

namespace App\Http\Controllers;

use App\Services\PtkpChangeException;
use App\Services\PtkpChangeService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Menu "PTKP change" of mobile ESS (the user, 16-12-2026). The employee is always the one of the token.
 * - GET  ptkp_change: the PTKP now, the choices, the family members, the requests sent before
 * - POST ptkp_change {ptkp_code, attachments: [{name, content}], family?: [...], note?}: to HR (HRIS > Personal Data Change)
 */
class PtkpChangeController extends BaseController
{
	public function index(Request $request): void
	{
		$data = $this->answer(fn () => $this->service($request)->overview());
		$this->jsonTrue(['data' => $data]);
	}

	public function store(Request $request): void
	{
		$data = $this->answer(fn () => $this->service($request)->send($request->only(['ptkp_code', 'attachments', 'family', 'note'])));
		$this->jsonTrue(['message' => __('domain.ptkp_change_sent'), 'data' => $data]);
	}

	private function service(Request $request): PtkpChangeService
	{
		$nik = (string) $this->getNik((string) $request->bearerToken());
		if ($nik === '') {
			$this->jsonFalse(__('domain.ptkp_change_not_available'), 401);
		}

		return new PtkpChangeService($nik);
	}

	/** runs the work; a refusal goes out with its own message, HRIS not reachable or failing is 503 */
	private function answer(callable $work): mixed
	{
		try {
			return $work();
		} catch (PtkpChangeException $e) {
			$this->jsonFalse($e->getMessage(), $e->getCode() ?: 422);
		} catch (RuntimeException) {
			$this->jsonFalse(__('domain.ptkp_change_not_available'), 503);
		}
	}
}
