<?php

namespace App\Support;

/**
 * Format checks of what the candidate types in the application form (QA B32, the user 11-12-2026; the old app only capped the
 * length): a phone number is digits with an optional + in front, and the KTP number of an Indonesian is the 16-digit NIK.
 * Spaces, dots, dashes and brackets are allowed as separators and do not count.
 */
class ContactFormat
{
	public const PHONE_MESSAGE = 'The :attribute must be a phone number: 8 to 15 digits, a + is allowed at the start.';
	public const KTP_MESSAGE = 'The KTP number (NIK) must be 16 digits.';

	/** The validation rule of a phone number (empty passes: required is checked by its own rule). */
	public static function phone(): \Closure
	{
		return function (string $attribute, mixed $value, \Closure $fail): void {
			if (blank($value)) return;
			if (!is_string($value) || !self::isPhone($value)) $fail(str_replace(':attribute', str_replace('_', ' ', $attribute), self::PHONE_MESSAGE));
		};
	}

	public static function isPhone(string $value): bool
	{
		return (bool)preg_match('/^\+?\d{8,15}$/', preg_replace('/[\s().\-]/', '', $value));
	}

	/** The KTP number is checked only for an Indonesian (kewarganegaraan INA): a foreigner types a passport number. */
	public static function isKtp(?string $value, ?string $kewarganegaraan): bool
	{
		if (blank($value) || $kewarganegaraan !== CandidateAddress::INDONESIA) return true;

		return (bool)preg_match('/^\d{16}$/', preg_replace('/[\s.\-]/', '', $value));
	}
}
