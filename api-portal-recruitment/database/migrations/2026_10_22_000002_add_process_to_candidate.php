<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The candidate's process from the PTK's recruitment template (spec 2026-10-22-recruitment-process-template-design.md, phase 2):
 * - trn_candidate_step: the template's steps are copied here when HR picks the candidate (the template is frozen once a PTK uses
 *   it, so the copy is the template). urutan = the stage. screening joins the steps; screening and psychotest have no table of
 *   their own, so HR's pass / fail of them is kept here (hasil, kode_alasan, catatan, diputuskan_*).
 * - trn_candidate_form: one row per form of the candidate's process, with HR's last decision on it (confirmed / rejected) and the
 *   submission that decision was about (keputusan_submitted_at, the stale-review guard). submitted_at is kept here only for the
 *   profile form and the candidate data; the other forms read it from their own tables.
 */
return new class extends Migration
{
    private const STEPS = ['screening', 'interview', 'technical_test', 'psychotest', 'document_administration', 'offering', 'mcu', 'onboarding'];
    private const OLD_STEPS = ['interview', 'technical_test', 'psychotest', 'document_administration', 'offering', 'mcu', 'onboarding'];

    private function enum(array $values): string
    {
        return "ENUM('" . implode("','", $values) . "')";
    }

    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        DB::statement('ALTER TABLE trn_candidate_step MODIFY tahapan ' . $this->enum(self::STEPS) . ' NOT NULL');
        Schema::table('trn_candidate_step', function (Blueprint $table) use ($hrMaster) {
            $table->unsignedSmallInteger('urutan')->default(1)->after('tahapan')->comment('Stage number from the template; the same number = parallel');
            $table->enum('hasil', ['passed', 'failed'])->nullable()->after('urutan')->comment('HR decision, only for steps without a table (screening, psychotest)');
            $table->string('kode_alasan', 10)->nullable()->after('hasil')->comment('FK to mst_alasan.kode');
            $table->text('catatan')->nullable()->after('kode_alasan');
            $table->string('diputuskan_by', 10)->nullable()->after('catatan')->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('diputuskan_at')->nullable()->after('diputuskan_by');

            $table->foreign('kode_alasan', 'FK_trn_candidate_step_kode_alasan_to_alasan')->references('kode')->on('mst_alasan')->onUpdate('cascade');
            $table->foreign('diputuskan_by', 'FK_trn_candidate_step_diputuskan_by_to_biodata')->references('nik')->on("{$hrMaster}.mst_biodata")->onUpdate('cascade');
        });

        Schema::create('trn_candidate_form', function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Forms of a candidate\'s process and HR\'s review of them');

            $table->id();
            $table->string('kode_candidate', 14)->comment('FK to trn_candidate.kode');
            $table->string('jenis_form', 30)->comment('App\Enums\CandidateForm value');
            $table->string('tahapan', 30)->comment('The step the form belongs to (App\Enums\RecruitmentStep value)');
            $table->dateTime('submitted_at')->nullable()->comment('Profile form and candidate data only: when the candidate (re)submitted them');
            $table->enum('keputusan', ['confirmed', 'rejected'])->nullable()->comment('HR\'s last decision');
            $table->dateTime('keputusan_submitted_at')->nullable()->comment('The submission the decision was about');
            $table->text('catatan')->nullable()->comment('Why HR rejected it');
            $table->string('reviewed_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('reviewed_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            $table->unique(['kode_candidate', 'jenis_form'], 'unique_trn_candidate_form_by_candidate_form');
            $table->foreign('kode_candidate', 'FK_trn_candidate_form_kode_candidate_to_candidate')->references('kode')->on('trn_candidate')->onUpdate('cascade');
            foreach (['reviewed_by', 'created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_trn_candidate_form_{$column}_to_biodata")->references('nik')->on("{$hrMaster}.mst_biodata")->onUpdate('cascade');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_candidate_form');
        Schema::table('trn_candidate_step', function (Blueprint $table) {
            $table->dropForeign('FK_trn_candidate_step_kode_alasan_to_alasan');
            $table->dropForeign('FK_trn_candidate_step_diputuskan_by_to_biodata');
            $table->dropColumn(['urutan', 'hasil', 'kode_alasan', 'catatan', 'diputuskan_by', 'diputuskan_at']);
        });
        DB::statement("DELETE FROM trn_candidate_step WHERE tahapan = 'screening'");
        DB::statement('ALTER TABLE trn_candidate_step MODIFY tahapan ' . $this->enum(self::OLD_STEPS) . ' NOT NULL');
    }
};
