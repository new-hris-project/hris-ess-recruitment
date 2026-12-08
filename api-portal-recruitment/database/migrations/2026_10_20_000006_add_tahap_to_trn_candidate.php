<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tab a candidate is in on the recruitment screen (App\Enums\CandidateStage): screening, user_review, interview, test,
 * offering, mcu, onboarding, hired or closed. Worked out by TrnCandidateModel::computeStage() and kept up to date by
 * refreshStage(); stored because the list filters and counts over every candidate. Empty until `php artisan
 * candidates:refresh-stage` has filled it for the candidates that exist before this column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->string('tahap', 20)->nullable()->after('status_rekrutmen')->comment('Tab of the recruitment screen, worked out from the status and the steps');
            $table->index('tahap', 'index_trn_candidate_by_tahap');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropIndex('index_trn_candidate_by_tahap');
            $table->dropColumn('tahap');
        });
    }
};
