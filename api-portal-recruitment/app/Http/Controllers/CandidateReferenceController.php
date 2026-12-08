<?php

namespace App\Http\Controllers;

use App\Http\Requests\CandidateReferenceRequest;
use App\Models\TrnCandidateReferenceModel;

/** /candidates/{kode}/references */
class CandidateReferenceController extends CandidateChildController
{
	protected function model(): string
	{
		return TrnCandidateReferenceModel::class;
	}

	protected function request(): string
	{
		return CandidateReferenceRequest::class;
	}

	protected function label(): string
	{
		return 'Candidate reference';
	}
}
