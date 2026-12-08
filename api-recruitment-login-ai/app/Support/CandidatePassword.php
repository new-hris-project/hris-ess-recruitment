<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Candidate passwords are encrypted (reversibly, so HR can show a generated one) with CANDIDATE_PASSWORD_KEY.
 * api-portal-recruitment has the same class and key: it encrypts the passwords HR generates, this service
 * decrypts them at login.
 */
class CandidatePassword
{
	private static function encrypter(): Encrypter
	{
		$key = (string) config('candidate.password_key');
		if (str_starts_with($key, 'base64:')) $key = base64_decode(substr($key, 7));
		if (strlen($key) !== 32) throw new RuntimeException('CANDIDATE_PASSWORD_KEY is missing or not 32 bytes.');

		return new Encrypter($key, 'AES-256-CBC');
	}

	public static function encrypt(string $password): string
	{
		return self::encrypter()->encryptString($password);
	}

	public static function decrypt(string $stored): string
	{
		return self::encrypter()->decryptString($stored);
	}

	/** Whether $password is the stored one. A value that cannot be decrypted never matches. */
	public static function matches(string $password, string $stored): bool
	{
		try {
			return hash_equals(self::decrypt($stored), $password);
		} catch (\Illuminate\Contracts\Encryption\DecryptException) {
			return false;
		}
	}
}
