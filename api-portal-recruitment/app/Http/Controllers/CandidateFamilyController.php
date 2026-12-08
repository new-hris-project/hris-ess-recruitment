<?php

namespace App\Http\Controllers;

use App\Http\Requests\CandidateFamilyRequest;
use App\Models\TrnCandidateFamilyModel;

/** /candidates/{kode}/families */
class CandidateFamilyController extends CandidateChildController
{
	protected function model(): string
	{
		return TrnCandidateFamilyModel::class;
	}

	protected function request(): string
	{
		return CandidateFamilyRequest::class;
	}

	protected function label(): string
	{
		return 'Candidate family';
	}
}
