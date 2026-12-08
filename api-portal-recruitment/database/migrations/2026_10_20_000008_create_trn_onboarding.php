<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Onboarding step: trn_onboarding, one attempt per row; the latest decides the step.
 * It holds the join date, the employee number (NIK) fixed at Posting, the reason when it is cancelled or failed, and the
 * number, date and revision of the PKWT/PKWTT letter ("No SPK", typed by HR). Everything else in the letter is read from
 * current data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_onboarding', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Onboarding attempts of a candidate (NIK posting and contract letter); the latest decides the step');

            $table->id();
            $table->string('kode_candidate', 14)->index('index_trn_onboarding_by_kode_candidate')->comment('FK to trn_candidate.kode');
            $table->unsignedBigInteger('id_offering')->comment('The passed offering this onboarding follows, FK to trn_offering.id');
            $table->enum('status', ['draft', 'posted', 'failed', 'cancelled'])->default('draft')->index('index_trn_onboarding_by_status');
            $table->date('tanggal_bergabung')->nullable()->comment('Join date: from the offer, editable while draft');
            $table->string('nik', 10)->nullable()->unique('unique_trn_onboarding_by_nik')->comment('Typed while draft or made by generate_nik() at Posting; empty when a draft is cancelled');
            $table->dateTime('posted_at')->nullable();
            $table->string('kode_alasan', 10)->nullable()->comment('Why it was cancelled or failed, FK to mst_alasan.kode');
            $table->text('catatan')->nullable();
            $table->dateTime('closed_at')->nullable()->comment('When it was cancelled or failed');
            $table->string('nomor_surat', 30)->nullable()->unique('unique_trn_onboarding_by_nomor_surat')->comment('No SPK, typed by HR when the letter is issued');
            $table->date('tanggal_surat')->nullable()->comment('Date of the latest issue of the letter');
            $table->unsignedSmallInteger('revisi_surat')->default(0)->comment('How many times the letter was issued again');
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            $table->foreign('kode_candidate', 'FK_trn_onboarding_kode_candidate_to_candidate')
                ->references('kode')->on('trn_candidate')->onUpdate('cascade');
            $table->foreign('id_offering', 'FK_trn_onboarding_id_offering_to_offering')->references('id')->on('trn_offering');
            $table->foreign('kode_alasan', 'FK_trn_onboarding_kode_alasan_to_alasan')
                ->references('kode')->on('mst_alasan')->onUpdate('cascade');
            $hrMaster = config('database.connections.hr_master_2026.database');
            foreach (['created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_trn_onboarding_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_onboarding');
    }
};
