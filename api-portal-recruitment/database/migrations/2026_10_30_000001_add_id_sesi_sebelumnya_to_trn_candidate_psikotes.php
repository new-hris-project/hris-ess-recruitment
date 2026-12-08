<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cancel a retest (the user's call, 2026-10-30): while the new attempt has no answers, HR can cancel it; the step goes back to the
 * attempt it used before (id_sesi_sebelumnya), or to none when it was the candidate's first psikotes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('trn_candidate_psikotes', 'id_sesi_sebelumnya')) return;
        Schema::table('trn_candidate_psikotes', function (Blueprint $table) {
            $table->unsignedBigInteger('id_sesi_sebelumnya')->nullable()->after('id_sesi');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate_psikotes', function (Blueprint $table) {
            $table->dropColumn('id_sesi_sebelumnya');
        });
    }
};
