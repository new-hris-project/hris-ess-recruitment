<?php

namespace App\Console\Commands;

use App\Models\TrnCandidateAccountModel;
use App\Models\TrnCandidatePersonalAccessTokenModel;
use Illuminate\Console\Command;

/**
 * Deletes the accounts whose deletion date has passed (set by api-portal-recruitment 7 days after the candidate
 * fails or withdraws) with their tokens, and clears expired tokens. The candidate's recruitment data stays.
 * Runs daily from the scheduler (routes in app/Console/Kernel.php); `schedule:run` must be on the server's cron.
 */
class PurgeCandidateAccounts extends Command
{
	protected $signature = 'candidate-accounts:purge';

	protected $description = 'Delete candidate accounts past their deletion date, and expired login tokens';

	public function handle(): int
	{
		$now = now(resolve('app_timezone'));

		$accounts = TrnCandidateAccountModel::whereNotNull('delete_at')->where('delete_at', '<=', $now)->get();
		foreach ($accounts as $account) {
			// tokens go with the account (FK on delete cascade)
			$account->delete();
			$this->line("deleted account {$account->id} ({$account->email}, candidate {$account->kode_candidate})");
		}

		$tokens = TrnCandidatePersonalAccessTokenModel::where('expires_at', '<', $now)->delete();

		$this->info("{$accounts->count()} account(s) deleted, $tokens expired token(s) removed.");

		return self::SUCCESS;
	}
}
