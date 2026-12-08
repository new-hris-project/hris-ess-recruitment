<?php

namespace App\Http\Requests;

class ResetPasswordRequest extends ApiRequest
{
	protected string $label = 'Password';

	public function rules(): array
	{
		return [
			'token' => ['required', 'string', 'max:200'],
			// the same rule as change-password: at least 8 characters, with letters and digits
			'new_password' => ['required', 'string', 'min:8', 'max:64', 'regex:/[A-Za-z]/', 'regex:/[0-9]/', 'confirmed'],
		];
	}

	public function messages(): array
	{
		return ['new_password.regex' => 'The new password must contain letters and digits.'];
	}
}
