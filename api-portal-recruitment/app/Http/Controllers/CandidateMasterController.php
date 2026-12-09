<?php

namespace App\Http\Controllers;

use App\Models\TrnCandidateModel;
use Illuminate\Http\Request;

/**
 * The master lists of the candidate forms for HR (HRIS edits the candidate detail with the same codes Portal 2 uses): the same
 * answers as GET /portal/masters and /portal/masters/{kota|kecamatan|institusi}, without a candidate login.
 */
class CandidateMasterController extends BaseController
{
	public function masters()
	{
		return app(PortalStatusController::class)->masters();
	}

	public function search(Request $request, string $list)
	{
		return app(PortalStatusController::class)->search($request, new TrnCandidateModel(), $list);
	}
}
