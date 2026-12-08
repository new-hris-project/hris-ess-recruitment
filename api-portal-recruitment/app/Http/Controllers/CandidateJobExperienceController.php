<?php

namespace App\Http\Controllers;

use App\Http\Requests\CandidateJobExperienceRequest;
use App\Models\TrnCandidateJobExperienceModel;

/** /candidates/{kode}/job-experiences */
class CandidateJobExperienceController extends CandidateChildController
{
	protected function model(): string
	{
		return TrnCandidateJobExperienceModel::class;
	}

	protected function request(): string
	{
		return CandidateJobExperienceRequest::class;
	}

	protected function label(): string
	{
		return 'Candidate job experience';
	}
}
