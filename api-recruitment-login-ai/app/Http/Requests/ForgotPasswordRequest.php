<?php

namespace App\Http\Requests;

use App\Models\TrnCandidateAccountModel;

class ForgotPasswordRequest extends ApiRequest
{
	protected string $label = 'Forgot password';

	protected function prepareForValidation(): void
	{
		if ($this->has('email')) $this->merge(['email' => TrnCandidateAccountModel::normalizeEmail($this->email)]);
	}

	public function rules(): array
	{
		return ['email' => ['required', 'email', 'max:100']];
	}
}
