<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UAT 2026-11-30: a psikotes retest (a new attempt for a candidate whose step already has one) is requested by the recruiter with
 * notes and approved by the Recruitment Asst. Manager / Manager (hris_web.recruitment.recruitment_process.approve_retest) before the
 * attempt is created and the candidate invited.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('trn_psikotes_retest_request')) return;
        Schema::create('trn_psikotes_retest_request', function (Blueprint $table) {
            $table->id();
            $table->string('kode_candidate', 15)->index();
            $table->string('kode_talent_request', 13)->nullable();
            $table->json('tests')->comment('Test keys of the new attempt (PesertaPsikotesModel::TESTS)');
            $table->dateTime('tanggal_awal');
            $table->dateTime('tanggal_akhir');
            $table->string('catatan', 1000)->comment("The recruiter's reason for the retest");
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->string('requested_by', 20)->nullable();
            $table->string('decided_by', 20)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('decided_catatan', 1000)->nullable()->comment("The manager's note / reject reason");
            $table->unsignedBigInteger('id_sesi')->nullable()->comment('trn_psikotes_sesi made on approve');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_psikotes_retest_request');
    }
};
