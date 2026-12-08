<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Screening approved by the PTK's users in MSS (spec 2026-11-04-screening-user-approval-design.md): HR's Pass on screening opens a
 * review; the PTK creator and its approvers (stored at Pass time) approve or reject it from MSS, the first decision wins. The
 * timeline gets a fourth actor, `user` (an employee deciding from MSS).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('trn_candidate_screening_review')) {
            Schema::create('trn_candidate_screening_review', function (Blueprint $table) {
                $table->id();
                $table->string('kode_candidate', 14)->comment('FK to trn_candidate.kode');
                $table->string('kode_talent_request', 20)->comment("The candidate's PTK when HR passed screening");
                $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
                $table->string('diputuskan_by', 20)->nullable()->comment('NIK of the user who approved or rejected');
                $table->dateTime('diputuskan_at')->nullable();
                $table->text('alasan')->nullable()->comment("The user's reject reason, typed in MSS; never shown to the candidate");
                $table->timestamps();
                $table->string('created_by', 20)->nullable()->comment('NIK of the HR who pressed Pass');
                $table->string('updated_by', 20)->nullable();

                $table->index(['kode_candidate', 'status'], 'IDX_screening_review_candidate_status');
                $table->foreign('kode_candidate', 'FK_screening_review_kode_candidate')
                    ->references('kode')->on('trn_candidate')->onUpdate('cascade')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('trn_candidate_screening_reviewer')) {
            Schema::create('trn_candidate_screening_reviewer', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_review');
                $table->string('nik', 20)->comment('A user who may decide: the PTK creator or one of its approvers');
                $table->enum('peran', ['requester', 'approver'])->comment('requester = the PTK creator (also when they are an approver)');
                $table->dateTime('created_at')->nullable();

                $table->unique(['id_review', 'nik'], 'UQ_screening_reviewer_review_nik');
                $table->index('nik', 'IDX_screening_reviewer_nik');
                $table->foreign('id_review', 'FK_screening_reviewer_id_review')
                    ->references('id')->on('trn_candidate_screening_review')->onDelete('cascade');
            });
        }

        DB::statement("ALTER TABLE trn_candidate_history MODIFY pelaku_tipe ENUM('hr', 'candidate', 'system', 'user') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("UPDATE trn_candidate_history SET pelaku_tipe = 'hr' WHERE pelaku_tipe = 'user'");
        DB::statement("ALTER TABLE trn_candidate_history MODIFY pelaku_tipe ENUM('hr', 'candidate', 'system') NOT NULL");
        Schema::dropIfExists('trn_candidate_screening_reviewer');
        Schema::dropIfExists('trn_candidate_screening_review');
    }
};
