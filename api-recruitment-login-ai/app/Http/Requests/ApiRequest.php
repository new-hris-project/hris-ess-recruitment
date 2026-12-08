<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Base for this API's form requests. Keeps the {success, message, data} error shape with HTTP 400,
 * and lets one request class serve both create (POST) and update (PUT/PATCH).
 */
abstract class ApiRequest extends FormRequest
{
	/** Name used in the validation error message, e.g. "Candidate". */
	protected string $label = 'Request';

	public function authorize(): bool
	{
		return true;
	}

	protected function isCreate(): bool
	{
		return $this->isMethod('POST');
	}

	/** "required" when creating, "sometimes" when updating, so updates can send only the changed fields. */
	protected function requiredOnCreate(): string
	{
		return $this->isCreate() ? 'required' : 'sometimes';
	}

	protected function failedValidation(Validator $validator): void
	{
		throw new HttpResponseException(response()->json([
			'success' => false,
			'message' => "{$this->label} validation failed.",
			'data' => $validator->errors()->getMessages(),
		], 400));
	}
}
