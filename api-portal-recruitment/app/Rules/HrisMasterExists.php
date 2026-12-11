<?php

namespace App\Rules;

use App\Support\HrisMasters;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;

/**
 * full-api: Rule::exists('hr_master.<table>', 'kode') against the HRIS API v1 masters. $where as ->where(col, val),
 * e.g. ['aktif' => 1]. Same message as exists.
 */
class HrisMasterExists implements ValidationRule, ValidatorAwareRule
{
	use KeepsExistsMessage;

	public function __construct(private string $table, private array $where = [])
	{
	}

	public function validate(string $attribute, mixed $value, Closure $fail): void
	{
		try {
			$ok = HrisMasters::exists($this->table, is_scalar($value) ? (string) $value : null, $this->where);
		} catch (\RuntimeException $e) {
			$fail($e->getMessage());
			return;
		}
		if (!$ok) {
			$fail($this->existsMessage($attribute));
		}
	}
}
