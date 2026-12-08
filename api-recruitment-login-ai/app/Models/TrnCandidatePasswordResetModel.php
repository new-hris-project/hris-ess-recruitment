<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_candidate_password_reset in the talent_recruitment database: a forgot-password link. The candidate holds
 * "id|token"; only sha256(token) is stored. A link works once (used_at) and until expires_at.
 */
class TrnCandidatePasswordResetModel extends ParentModel
{
	protected $fillable = ['id_candidate_account', 'token', 'expires_at', 'used_at'];

	protected $hidden = ['token'];

	protected $casts = [
		'expires_at' => 'datetime:Y-m-d H:i:s',
		'used_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_password_reset';
	}

	public function account(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateAccountModel::class, 'id_candidate_account');
	}

	/** A new link for the account; the account's older unused links stop working. Returns [row, "id|token"]. */
	public static function issue(TrnCandidateAccountModel $account, \Carbon\Carbon $expiresAt): array
	{
		static::where('id_candidate_account', $account->id)->whereNull('used_at')->delete();
		$plain = bin2hex(random_bytes(32));
		$row = static::create(['id_candidate_account' => $account->id, 'token' => hash('sha256', $plain), 'expires_at' => $expiresAt]);

		return [$row, "{$row->id}|{$plain}"];
	}

	/** The unused, unexpired link for "id|token" whose account is still usable, or null. */
	public static function findValid(?string $value): ?self
	{
		$parts = explode('|', (string) $value, 2);
		if (count($parts) !== 2 || !ctype_digit($parts[0])) return null;

		$row = static::with('account')->find((int) $parts[0]);
		if (!$row || !hash_equals($row->token, hash('sha256', $parts[1]))) return null;
		if ($row->used_at || $row->expires_at->lt(now(resolve('app_timezone')))) return null;

		return $row->account?->isUsable() ? $row : null;
	}
}
