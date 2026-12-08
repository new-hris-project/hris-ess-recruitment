<?php

namespace App\Http\Controllers;

use App\Http\Requests\CandidateLoginRequest;
use App\Http\Requests\ChangePasswordRequest;
use App\Models\TrnCandidateAccountModel;
use App\Models\TrnCandidatePersonalAccessTokenModel;
use App\Support\CandidatePassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Candidate login for Portal 2 (/api/candidate/...). HR creates the account in api-portal-recruitment; the token
 * issued here is what the Portal 2 routes of api-portal-recruitment accept.
 */
class CandidateAuthController extends BaseController
{
	/**
	 * POST /candidate/login {email, password}. One answer (401) for an unknown email, a wrong password and an
	 * expired account, so the endpoint can't be used to find out which emails have accounts.
	 */
	public function login(CandidateLoginRequest $request)
	{
		$email = $request->validated('email');
		$limiterKey = 'candidate-login:' . $email;
		if (RateLimiter::tooManyAttempts($limiterKey, config('candidate.max_attempts'))) {
			$minutes = (int) ceil(RateLimiter::availableIn($limiterKey) / 60);
			return $this->jsonFalse("Too many failed logins. Try again in $minutes minute(s).", 429);
		}

		$account = TrnCandidateAccountModel::with('candidate')->where('email', $email)->first();
		if (!$account || !CandidatePassword::matches($request->validated('password'), $account->password) || !$account->isUsable() || !$account->candidate) {
			RateLimiter::hit($limiterKey, config('candidate.lockout_minutes') * 60);
			return $this->jsonFalse('Email or password is wrong, or your access has expired.', 401);
		}
		RateLimiter::clear($limiterKey);

		$now = now(resolve('app_timezone'));
		$expiresAt = $now->copy()->addHours(config('candidate.token_hours'))->min($account->usableUntil());
		[, $token] = DB::transaction(function () use ($account, $expiresAt, $now) {
			$account->update(['last_login_at' => $now]);
			return TrnCandidatePersonalAccessTokenModel::issue($account, $expiresAt);
		});

		return $this->jsonTrue(['data' => [
			'token' => $token,
			'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
			'must_change_password' => $account->is_password_temporary,
			'candidate' => $account->candidate->summary(),
		]]);
	}

	/**
	 * POST /candidate/change-password {old_password, new_password, new_password_confirmation}. Clears the temporary
	 * flag (HR can no longer view it) and logs out every other session; the current token keeps working.
	 */
	public function changePassword(ChangePasswordRequest $request)
	{
		$token = $this->candidateToken($request);
		$account = $token->account;

		if (!CandidatePassword::matches($request->validated('old_password'), $account->password)) {
			return $this->jsonFalse('The old password is wrong.', 400);
		}

		DB::transaction(function () use ($account, $token, $request) {
			$account->update([
				'password' => CandidatePassword::encrypt($request->validated('new_password')),
				'is_password_temporary' => false,
			]);
			$account->tokens()->whereKeyNot($token->id)->delete();
		});

		return $this->jsonTrue('Your password has been changed.');
	}

	/** POST /candidate/logout: ends the current session only. */
	public function logout(Request $request)
	{
		$this->candidateToken($request)->delete();

		return $this->jsonTrue('You have been logged out.');
	}

	/** GET /candidate/me: the account and the current candidate. */
	public function me(Request $request)
	{
		$token = $this->candidateToken($request);
		$account = $token->account->load('candidate');

		return $this->jsonTrue(['data' => [
			'email' => $account->email,
			'expired_at' => $account->expired_at->format('Y-m-d H:i:s'),
			'delete_at' => $account->delete_at?->format('Y-m-d H:i:s'),
			'must_change_password' => $account->is_password_temporary,
			'token_expires_at' => $token->expires_at->format('Y-m-d H:i:s'),
			'candidate' => $account->candidate?->summary(),
		]]);
	}

	/** The token row ValidateCandidateToken put on the request. */
	private function candidateToken(Request $request): TrnCandidatePersonalAccessTokenModel
	{
		return $request->attributes->get('candidate_token');
	}
}
