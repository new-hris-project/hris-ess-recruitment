<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The timeline of a candidate: one row per action that changed the process (see App\Enums\CandidateAction), written by
 * App\Support\CandidateHistory in the same transaction as the action. Append-only. Candidates that exist before this table
 * have no history. dari / ke are the progress of the step (tahapan) before and after the action, or, for a candidate-level
 * action, the status it set; both empty when the action changed no status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_candidate_history', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Timeline of a candidate: what happened, by whom, when');

            $table->id();
            $table->string('kode_candidate', 14)->comment('FK to trn_candidate.kode');
            $table->string('aksi', 40)->comment('App\Enums\CandidateAction');
            $table->string('tahapan', 30)->nullable()->comment('The step the action belongs to (RecruitmentStep); empty for a candidate-level action');
            $table->string('dari', 30)->nullable()->comment('Status before: the step progress, or the candidate status for a candidate-level action');
            $table->string('ke', 30)->nullable()->comment('Status after');
            $table->enum('pelaku_tipe', ['hr', 'candidate', 'system']);
            $table->string('nik', 10)->nullable()->comment('NIK of the HR user (no FK: a NIK missing from mst_biodata must never block an action); empty for candidate and system');
            $table->string('kode_alasan', 10)->nullable()->comment('Reason when there is one, FK to mst_alasan.kode');
            $table->text('catatan')->nullable();
            $table->unsignedBigInteger('id_referensi')->nullable()->comment('Id of the interview, test, MCU, document administration, offering or proposal concerned');
            $table->dateTime('created_at');

            $table->index(['kode_candidate', 'created_at'], 'index_trn_candidate_history_by_candidate');

            $table->foreign('kode_candidate', 'FK_trn_candidate_history_kode_candidate_to_candidate')
                ->references('kode')->on('trn_candidate')
                ->onUpdate('cascade');
            $table->foreign('kode_alasan', 'FK_trn_candidate_history_kode_alasan_to_alasan')
                ->references('kode')->on('mst_alasan')
                ->onUpdate('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_candidate_history');
    }
};
