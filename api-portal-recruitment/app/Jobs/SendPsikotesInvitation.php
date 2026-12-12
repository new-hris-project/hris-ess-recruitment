<?php

namespace App\Jobs;

use App\Mail\PsikotesInvitationEmail;
use App\Support\PsikotesApi;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * One psikotes invitation (spec 2026-10-26-email-queue-design.md). Carries only the participant's email; the password is decrypted
 * when it is sent. No psikotes account or an undecryptable password is logged and dropped at once; a failed send is tried 3 times a
 * minute apart. There is no timeline for it: a failure is only logged, as before. On sync a failure is logged, never thrown.
 * full-api (12-12-2026): the account, its password and the schedule come from api-psikotes (it owns the psikotes database).
 */
class SendPsikotesInvitation implements ShouldQueue
{
	use Dispatchable, InteractsWithQueue, Queueable;

	public int $tries = 3;
	public int $backoff = 60;

	public function __construct(public string $email)
	{
	}

	public function handle(): void
	{
		try {
			$invite = PsikotesApi::data('GET', 'invitation', ['email' => $this->email]);
			if (empty($invite['found'])) {
				$this->drop('no psikotes account');
				return;
			}
			if (!isset($invite['password'])) {
				$this->drop('the password cannot be decrypted');
				return;
			}

			// the schedule of the attempt the participant takes now: the latest (its batch's, or its own)
			Mail::to($this->email)->send(new PsikotesInvitationEmail($this->email, (string) $invite['password'], $invite['start'] ?? null, $invite['end'] ?? null));
		} catch (Throwable $e) {
			if ($this->job?->getConnectionName() !== 'sync') throw $e;
			$this->failed($e);
		}
	}

	public function failed(Throwable $e): void
	{
		Log::info('Email tidak terkirim ' . $this->email . "\nError : " . $e->getMessage());
	}

	/** Can never be sent: logged, no retries. */
	private function drop(string $reason): void
	{
		$this->failed(new RuntimeException($reason));
		$this->delete();
	}
}
