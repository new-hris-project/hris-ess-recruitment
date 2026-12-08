<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The recruitment process template (spec 2026-10-22-recruitment-process-template-design.md). Every table's key is a generated kode
 * (prefix + counter, App\Models\Concerns\GeneratesSequentialKode):
 * - mst_recruitment_template (RTP001): a named process.
 * - mst_recruitment_template_step (RTS001): its steps; urutan orders the stages, steps with the same urutan run in parallel.
 *   Onboarding is always the last stage, alone (enforced in the application).
 * - mst_recruitment_template_step_form (RTF001): the forms the candidate fills in at a step; a form at most once per template.
 * - mst_recruitment_template_so_detail (RTL001): which template an org-structure slot uses from tanggal_efektif on (rows are kept
 *   as the history). No slot = the general template, for slots without one. One row per slot (or general) and date, enforced in
 *   the application for the general rows (a unique key lets several NULLs through).
 * - trn_talent_request.kode_recruitment_template: the template the PTK got when it was filed; it never changes.
 */
return new class extends Migration
{
    private function base(Blueprint $table, string $comment): void
    {
        $table->engine = 'InnoDB';
        $table->charset = 'utf8mb4';
        $table->collation = 'utf8mb4_general_ci';
        $table->comment($comment);
    }

    private function audit(Blueprint $table, string $name, string $hrMaster): void
    {
        $table->dateTime('created_at')->nullable();
        $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        $table->dateTime('updated_at')->nullable();
        $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        foreach (['created_by', 'updated_by'] as $column) {
            $table->foreign($column, "FK_{$name}_{$column}_to_biodata")
                ->references('nik')->on("{$hrMaster}.mst_biodata")
                ->onUpdate('cascade');
        }
    }

    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::create('mst_recruitment_template', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, 'Recruitment process template: steps in stages and the forms of each step');

            $table->string('kode', 10)->primary()->comment('RTP001, generated');
            $table->string('nama', 150);
            $table->boolean('aktif')->default(true)->comment('An inactive template gets no new slot links; existing links keep working');
            $this->audit($table, 'mst_recruitment_template', $hrMaster);
        });

        Schema::create('mst_recruitment_template_step', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, 'Steps of a recruitment template; the same urutan = a parallel stage');

            $table->string('kode', 10)->primary()->comment('RTS001, generated');
            $table->string('kode_template', 10)->comment('FK to mst_recruitment_template.kode');
            $table->unsignedSmallInteger('urutan')->comment('Stage number 1..n; onboarding is the last stage, alone');
            $table->string('tahapan', 30)->comment('App\Enums\RecruitmentStep value');
            $this->audit($table, 'mst_recruitment_template_step', $hrMaster);

            $table->unique(['kode_template', 'tahapan'], 'unique_mst_recruitment_template_step_by_tahapan');
            $table->foreign('kode_template', 'FK_mst_recruitment_template_step_to_template')
                ->references('kode')->on('mst_recruitment_template')
                ->onUpdate('cascade')->onDelete('cascade');
        });

        Schema::create('mst_recruitment_template_step_form', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, 'Forms the candidate fills in at a step of a recruitment template');

            $table->string('kode', 10)->primary()->comment('RTF001, generated');
            $table->string('kode_template', 10)->comment('FK to mst_recruitment_template.kode; repeated from the step so a form is unique per template');
            $table->string('kode_template_step', 10)->comment('FK to mst_recruitment_template_step.kode');
            $table->string('jenis_form', 30)->comment('App\Enums\CandidateForm value');
            $this->audit($table, 'mst_recruitment_template_step_form', $hrMaster);

            $table->unique(['kode_template', 'jenis_form'], 'unique_mst_recruitment_template_step_form_by_form');
            $table->foreign('kode_template', 'FK_mst_recruitment_template_step_form_to_template')
                ->references('kode')->on('mst_recruitment_template')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('kode_template_step', 'FK_mst_recruitment_template_step_form_to_step')
                ->references('kode')->on('mst_recruitment_template_step')
                ->onUpdate('cascade')->onDelete('cascade');
        });

        Schema::create('mst_recruitment_template_so_detail', function (Blueprint $table) use ($hrMaster) {
            $this->base($table, 'Which recruitment template an org-structure slot uses from a date on; no slot = the general template');

            $table->string('kode', 10)->primary()->comment('RTL001, generated');
            $table->string('kode_template', 10)->comment('FK to mst_recruitment_template.kode');
            $table->unsignedBigInteger('id_struktur_organisasi_detail')->nullable()
                ->comment('FK to hr_master.mst_struktur_organisasi_detail.id; NULL = the general template');
            $table->date('tanggal_efektif')->comment('The latest row dated today or earlier applies');
            $this->audit($table, 'mst_recruitment_template_so_detail', $hrMaster);

            $table->unique(['id_struktur_organisasi_detail', 'tanggal_efektif'], 'unique_mst_recruitment_template_so_detail_by_slot_date');
            $table->index('tanggal_efektif', 'index_mst_recruitment_template_so_detail_by_date');
            $table->foreign('kode_template', 'FK_mst_recruitment_template_so_detail_to_template')
                ->references('kode')->on('mst_recruitment_template')
                ->onUpdate('cascade');
            $table->foreign('id_struktur_organisasi_detail', 'FK_mst_recruitment_template_so_detail_to_so_detail')
                ->references('id')->on("{$hrMaster}.mst_struktur_organisasi_detail");
        });

        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->string('kode_recruitment_template', 10)->nullable()->after('id_struktur_organisasi_detail')
                ->comment('Template the PTK got when filed (FK to mst_recruitment_template.kode); never changes');
            $table->foreign('kode_recruitment_template', 'FK_trn_talent_request_to_recruitment_template')
                ->references('kode')->on('mst_recruitment_template')
                ->onUpdate('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->dropForeign('FK_trn_talent_request_to_recruitment_template');
            $table->dropColumn('kode_recruitment_template');
        });
        Schema::dropIfExists('mst_recruitment_template_so_detail');
        Schema::dropIfExists('mst_recruitment_template_step_form');
        Schema::dropIfExists('mst_recruitment_template_step');
        Schema::dropIfExists('mst_recruitment_template');
    }
};
