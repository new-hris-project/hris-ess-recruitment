<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Interview scheduling and scoring.
 * - mst_interview_kriteria: shared library of criteria (no score or notes). The text is locked once a score row uses it
 *   (enforced in the application); deactivate with aktif = 0 instead of editing.
 * - trn_interview: one schedule row. A session can be joint or separate: HR and user roles sit on the interviewer row.
 * - trn_interview_interviewer: who interviews, their side (peran), their own scale (skor_max) and recommendation.
 * - trn_interview_score: one row per interviewer per chosen criterion; skor stays NULL until filled.
 * HR score / user score are not stored: average of skor / skor_max over that side's interviewers.
 * kode_talent_request has no FK yet (trn_talent_request does not exist in this database).
 */
return new class extends Migration
{
    private function base(Blueprint $table): void
    {
        $table->engine = 'InnoDB';
        $table->charset = 'utf8mb4';
        $table->collation = 'utf8mb4_general_ci';
    }

    private function audit(Blueprint $table, string $name): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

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

        Schema::create('mst_interview_kriteria', function (Blueprint $table) {
            $this->base($table);
            $table->comment('Interview criteria library');

            $table->id();
            $table->string('header', 100);
            $table->string('subheader', 100)->nullable();
            $table->text('deskripsi')->nullable();
            $table->boolean('aktif')->default(true);
            $this->audit($table, 'mst_interview_kriteria');
        });

        Schema::create('trn_interview', function (Blueprint $table) {
            $this->base($table);
            $table->comment('Interview schedule');

            $table->id();
            $table->string('kode_talent_request', 13)->nullable()->index('index_trn_interview_by_kode_talent_request')->comment('trn_talent_request.kode (FK to be added later)');
            $table->string('kode_candidate', 14)->index('index_trn_interview_by_kode_candidate')->comment('FK to trn_candidate.kode');
            $table->dateTime('waktu_mulai');
            $table->dateTime('waktu_selesai')->nullable();
            $table->string('lokasi', 255)->nullable();
            $table->string('link', 255)->nullable();
            $table->unsignedBigInteger('kode_interview_sebelumnya')->nullable()->comment('Session this one replaces when rescheduled');
            $table->enum('status', ['scheduled', 'done', 'rescheduled', 'cancelled', 'no_show'])
                ->default('scheduled')->index('index_trn_interview_by_status')
                ->comment('cancelled = called off, no_show = candidate did not attend');
            $this->audit($table, 'trn_interview');

            $table->foreign('kode_candidate', 'FK_trn_interview_kode_candidate_to_candidate')
                ->references('kode')->on('trn_candidate')
                ->onUpdate('cascade');
            $table->foreign('kode_interview_sebelumnya', 'FK_trn_interview_kode_interview_sebelumnya_to_interview')
                ->references('id')->on('trn_interview')
                ->onUpdate('cascade');
        });

        Schema::create('trn_interview_interviewer', function (Blueprint $table) use ($hrMaster) {
            $this->base($table);
            $table->comment('Interviewers of an interview, with their own scale and recommendation');

            $table->unsignedBigInteger('kode_interview');
            $table->string('nik', 10)->comment('FK to hr_master.mst_biodata.nik');
            $table->enum('peran', ['hr', 'user']);
            $table->unsignedTinyInteger('skor_max')->default(5)->comment('Top of this interviewer scale, 3 to 10; scores run 0..skor_max');
            $table->enum('rekomendasi', ['lanjut', 'tidak_lanjut', 'pertimbangkan'])->nullable();
            $this->audit($table, 'trn_interview_interviewer');

            $table->primary(['kode_interview', 'nik'], 'PK_trn_interview_interviewer');
            $table->foreign('kode_interview', 'FK_trn_interview_interviewer_kode_interview_to_interview')
                ->references('id')->on('trn_interview')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('nik', 'FK_trn_interview_interviewer_nik_to_biodata')
                ->references('nik')->on("{$hrMaster}.mst_biodata")
                ->onUpdate('cascade');
        });

        Schema::create('trn_interview_score', function (Blueprint $table) {
            $this->base($table);
            $table->comment('Score per interviewer per chosen criterion');

            $table->id();
            $table->unsignedBigInteger('kode_interview');
            $table->string('nik', 10)->comment('Interviewer, FK to trn_interview_interviewer');
            $table->unsignedBigInteger('kode_kriteria');
            $table->unsignedTinyInteger('skor')->nullable()->comment('0..skor_max of the interviewer; NULL until filled');
            $table->text('catatan')->nullable();
            $this->audit($table, 'trn_interview_score');

            $table->unique(['kode_interview', 'nik', 'kode_kriteria'], 'unique_trn_interview_score_by_interviewer_kriteria');
            $table->foreign(['kode_interview', 'nik'], 'FK_trn_interview_score_to_interviewer')
                ->references(['kode_interview', 'nik'])->on('trn_interview_interviewer')
                ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('kode_kriteria', 'FK_trn_interview_score_kode_kriteria_to_kriteria')
                ->references('id')->on('mst_interview_kriteria')
                ->onUpdate('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_interview_score');
        Schema::dropIfExists('trn_interview_interviewer');
        Schema::dropIfExists('trn_interview');
        Schema::dropIfExists('mst_interview_kriteria');
    }
};
