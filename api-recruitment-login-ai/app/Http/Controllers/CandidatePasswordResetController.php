<?php

namespace App\Http\Controllers;

use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Mail\RecruitmentEmail;
use App\Models\TrnCandidateAccountModel;
use App\Models\TrnCandidatePasswordResetModel;
use App\Support\CandidatePassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Forgot password for Portal 2 (/api/candidate/forgot-password, /reset-password). No token: the candidate cannot log in.
 * The emailed link opens the career site's reset page, which posts the token and the new password here.
 */
class CandidatePasswordResetController extends BaseController
{
	private const ANSWER = 'If this email has a portal account, we have sent a link to set a new password.';

	/**
	 * POST /candidate/forgot-password {email}. Always the same 200 answer, so it cannot tell which emails have accounts.
	 * Sends a link only for an account that can still log in. At most reset_max_requests per email per window.
	 */
	public function forgot(ForgotPasswordRequest $request)
	{
		$email = $request->validated('email');
		$limiterKey = 'candidate-forgot:' . $email;
		if (RateLimiter::tooManyAttempts($limiterKey, config('candidate.reset_max_requests'))) return $this->jsonTrue(self::ANSWER);
		RateLimiter::hit($limiterKey, config('candidate.reset_window_minutes') * 60);

		$account = TrnCandidateAccountModel::with('candidate')->where('email', $email)->first();
		if (!$account || !$account->isUsable() || !$account->candidate) return $this->jsonTrue(self::ANSWER);

		$expiresAt = now(resolve('app_timezone'))->addMinutes(config('candidate.reset_minutes'));
		[, $token] = DB::transaction(fn() => TrnCandidatePasswordResetModel::issue($account, $expiresAt));

		try {
			Mail::to($account->email)->send(new RecruitmentEmail(
				body: 'Kami menerima permintaan untuk mengatur ulang password **Portal Rekrutmen** Anda. Klik tombol di bawah ini untuk membuat password baru.',
				subjectLine: 'Atur ulang password Portal Rekrutmen',
				recipientName: trim($account->candidate->nama_depan . ' ' . $account->candidate->nama_belakang),
				actionUrl: config('candidate.reset_url') . '?token=' . urlencode($token),
				actionText: 'Atur Ulang Password',
				outro: 'Tautan ini hanya bisa dipakai sekali dan berlaku ' . config('candidate.reset_minutes') . " menit.\nJika Anda tidak meminta ini, abaikan email ini; password Anda tidak berubah.",
			));
		} catch (\Throwable $e) {
			Log::warning("Password reset email to {$account->email} failed: {$e->getMessage()}");
		}

		return $this->jsonTrue(self::ANSWER);
	}

	/**
	 * POST /candidate/reset-password {token, new_password, new_password_confirmation}. 400 for a wrong, used or expired
	 * link. Sets the password (no longer temporary), uses up the link and ends every session.
	 */
	public function reset(ResetPasswordRequest $request)
	{
		$reset = TrnCandidatePasswordResetModel::findValid($request->validated('token'));
		if (!$reset) return $this->jsonFalse('This link is no longer valid. Ask for a new one.', 400);

		DB::transaction(function () use ($reset, $request) {
			$reset->account->update([
				'password' => CandidatePassword::encrypt($request->validated('new_password')),
				'is_password_temporary' => false,
			]);
			$reset->account->tokens()->delete();
			$reset->update(['used_at' => now(resolve('app_timezone'))]);
		});

		return $this->jsonTrue('Your password has been set. Please log in.');
	}
}
