<?php

namespace App\Http\Requests;

use App\Models\TrnCandidateAccountModel;

class CandidateLoginRequest extends ApiRequest
{
	protected string $label = 'Login';

	protected function prepareForValidation(): void
	{
		if ($this->has('email')) $this->merge(['email' => TrnCandidateAccountModel::normalizeEmail($this->email)]);
	}

	public function rules(): array
	{
		return [
			'email' => ['required', 'string', 'max:100'],
			'password' => ['required', 'string', 'max:100'],
		];
	}
}
