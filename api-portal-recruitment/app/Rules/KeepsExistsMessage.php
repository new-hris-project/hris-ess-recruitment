<?php

namespace App\Rules;

use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/** full-api: the HRIS rules answer with the request's own "<field>.exists" message, as Rule::exists did, else validation.exists. */
trait KeepsExistsMessage
{
	protected ?Validator $validator = null;

	public function setValidator($validator): static
	{
		$this->validator = $validator;

		return $this;
	}

	protected function existsMessage(string $attribute): string
	{
		foreach ($this->validator?->customMessages ?? [] as $key => $message) {
			if ($key === "$attribute.exists" || (str_ends_with($key, '.exists') && Str::is(substr($key, 0, -7), $attribute))) {
				return $message;
			}
		}

		return __('validation.exists');
	}
}
