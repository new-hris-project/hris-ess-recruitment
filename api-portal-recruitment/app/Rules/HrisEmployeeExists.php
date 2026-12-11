<?php

namespace App\Rules;

use App\Support\HrisPeople;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;

/**
 * full-api: Rule::exists('hr_master.mst_biodata', 'nik') against the HRIS API v1. $employedOnly adds the old
 * "tanggal_resign null or later than today". Same message as exists.
 */
class HrisEmployeeExists implements ValidationRule, ValidatorAwareRule
{
	use KeepsExistsMessage;

	public function __construct(private bool $employedOnly = false)
	{
	}

	public function validate(string $attribute, mixed $value, Closure $fail): void
	{
		try {
			$row = is_scalar($value) ? HrisPeople::find((string) $value) : null;
		} catch (\RuntimeException $e) {
			$fail($e->getMessage());
			return;
		}
		if (!$row || ($this->employedOnly && !HrisPeople::employed($row))) {
			$fail($this->existsMessage($attribute));
		}
	}
}
