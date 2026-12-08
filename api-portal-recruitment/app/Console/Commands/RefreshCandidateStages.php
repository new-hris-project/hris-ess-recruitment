<?php

namespace App\Console\Commands;

use App\Enums\CandidateStage;
use App\Models\TrnCandidateModel;
use Illuminate\Console\Command;

/**
 * Fills trn_candidate.tahap (the tab of the recruitment screen) for every candidate, active or not, and repairs any that
 * drifted. Safe to run again. Run it once after the migration that adds the column.
 */
class RefreshCandidateStages extends Command
{
	protected $signature = 'candidates:refresh-stage';

	protected $description = 'Work out and store the recruitment stage (tahap) of every candidate';

	public function handle(): int
	{
		$changed = 0;
		$total = 0;
		$byStage = array_fill_keys(array_column(CandidateStage::cases(), 'value'), 0);

		TrnCandidateModel::query()->orderBy('kode')->chunk(100, function ($candidates) use (&$changed, &$total, &$byStage) {
			foreach ($candidates as $candidate) {
				$before = $candidate->tahap;
				$candidate->refreshStage();
				$total++;
				if ($before !== $candidate->tahap) $changed++;
				$byStage[$candidate->computeStage()->value]++;
			}
		});

		$this->info("$total candidates checked, $changed changed.");
		foreach ($byStage as $stage => $count) $this->line(str_pad($stage, 12) . $count);

		return self::SUCCESS;
	}
}
