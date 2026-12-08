<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The psikotes attempt a candidate's Psychotest step uses (the user's call, 2026-10-29): one made for this candidate (a new
 * psikotes or a retest), or the email's latest attempt from another PTK / batch that the recruiter chose to use
 * (digunakan_ulang). Results, report and Pass read this attempt. The candidate who already has psikotes gets its attempt 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('trn_candidate_psikotes')) {
            Schema::create('trn_candidate_psikotes', function (Blueprint $table) {
                $table->string('kode_candidate', 20)->primary();
                $table->unsignedBigInteger('id_sesi');
                $table->boolean('digunakan_ulang')->default(false);
                $table->dateTime('created_at')->nullable();
                $table->string('created_by', 10)->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->string('updated_by', 10)->nullable();
            });
        }

        $sesi = resolve('db_prefix') . resolve('db_psikotes') . 'trn_psikotes_sesi';
        DB::statement("
            INSERT IGNORE INTO trn_candidate_psikotes (kode_candidate, id_sesi, digunakan_ulang, created_at, updated_at)
            SELECT s.kode_candidate, MAX(s.id), 0, NOW(), NOW() FROM $sesi s
            WHERE s.kode_candidate IS NOT NULL
            GROUP BY s.kode_candidate
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_candidate_psikotes');
    }
};
