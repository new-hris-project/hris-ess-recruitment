<?php

use App\Models\TrnCandidateModel;
use Illuminate\Database\Migrations\Migration;

/**
 * Every step's result and date on trn_candidate_step for the existing candidates (the user's call, 2026-10-29: reports read one
 * table). Steps that follow their own records (interview confirmed by the user, document administration, offering, MCU,
 * onboarding) get hasil + diputuskan_at from the date of that record; HR's own Pass / Fail rows stay as they are.
 * From now on TrnCandidateModel::recalculateRecruitmentStatus() keeps them up to date.
 */
return new class extends Migration
{
    public function up(): void
    {
        TrnCandidateModel::query()->orderBy('kode')->each(function (TrnCandidateModel $candidate) {
            $candidate->stampStepResults($candidate->stepsWithProgress(), null);
        });
    }

    public function down(): void
    {
        // the results stay: they describe what happened
    }
};
