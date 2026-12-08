<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a candidate came from (App\Enums\CandidateSource: career_portal, manual_input, candidate_pool = trn_talent_pool) and
 * when the candidate entered the stage (tahap) it is in. Every existing candidate came through the career portal; tahap_at stays
 * empty for them until their stage next changes (the time they entered the current stage is unknown).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->string('sumber', 20)->default('career_portal')->after('kode_applied_candidate')->comment('career_portal, manual_input or candidate_pool');
            $table->dateTime('tahap_at')->nullable()->after('tahap')->comment('When the candidate entered the current tahap');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropColumn(['sumber', 'tahap_at']);
        });
    }
};
