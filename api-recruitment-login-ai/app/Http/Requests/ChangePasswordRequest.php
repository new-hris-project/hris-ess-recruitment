<?php

namespace App\Http\Requests;

class ChangePasswordRequest extends ApiRequest
{
	protected string $label = 'Password';

	public function rules(): array
	{
		return [
			'old_password' => ['required', 'string', 'max:100'],
			// at least 8 characters, with letters and digits
			'new_password' => ['required', 'string', 'min:8', 'max:64', 'regex:/[A-Za-z]/', 'regex:/[0-9]/', 'confirmed', 'different:old_password'],
		];
	}

	public function messages(): array
	{
		return [
			'new_password.regex' => 'The new password must contain letters and digits.',
		];
	}
}
