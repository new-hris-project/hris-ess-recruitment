<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_candidate_personal_access_token in the talent_recruitment database. The client holds "id|token";
 * only the SHA-256 of token is stored, so api-portal-recruitment can check it without sharing a key.
 */
class TrnCandidatePersonalAccessTokenModel extends ParentModel
{
	protected $fillable = ['id_candidate_account', 'token', 'expires_at', 'last_used_at'];

	protected $hidden = ['token'];

	protected $casts = [
		'expires_at' => 'datetime:Y-m-d H:i:s',
		'last_used_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_personal_access_token';
	}

	public function account(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateAccountModel::class, 'id_candidate_account');
	}

	/** A new token for the account; returns [the row, the "id|token" string for the client]. */
	public static function issue(TrnCandidateAccountModel $account, \Carbon\Carbon $expiresAt): array
	{
		$plain = bin2hex(random_bytes(32));
		$row = static::create([
			'id_candidate_account' => $account->id,
			'token' => hash('sha256', $plain),
			'expires_at' => $expiresAt,
		]);

		return [$row, "{$row->id}|{$plain}"];
	}

	/**
	 * The token row for a bearer string "id|token", with its account, or null when the format is wrong, the token is
	 * unknown or expired, or the account is no longer usable.
	 */
	public static function findValid(?string $bearer): ?self
	{
		$parts = explode('|', (string) $bearer, 2);
		if (count($parts) !== 2 || !ctype_digit($parts[0])) return null;

		$row = static::with('account')->find((int) $parts[0]);
		if (!$row || !hash_equals($row->token, hash('sha256', $parts[1]))) return null;
		if ($row->expires_at->lt(now(resolve('app_timezone'))) || !$row->account || !$row->account->isUsable()) return null;

		return $row;
	}
}
