<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recruitment steps after the interview.
 * - trn_candidate_step: the steps HR chose for one candidate. A step has happened when its own table has a row.
 * - trn_candidate: status_rekrutmen (summary over the steps), kode_alasan_withdraw, and confirmed_at
 *   (when the candidate passed the interview; kept after a release so the interview still shows as passed).
 * - trn_technical_test: a test assigned to a candidate, answered with a .zip through Portal 2.
 * Existing candidates get the list [interview] and a summary taken from their current status.
 */
return new class extends Migration
{
    private const STEPS = ['interview', 'technical_test', 'psychotest', 'document_administration', 'offering', 'mcu', 'onboarding'];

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

        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->enum('status_rekrutmen', ['in_process', 'failed', 'withdrawn', 'completed'])
                ->default('in_process')->after('status')->index('index_trn_candidate_by_status_rekrutmen')
                ->comment('Summary over the step list; withdrawn is set by HR, the rest from the steps');
            $table->string('kode_alasan_withdraw', 10)->nullable()->after('status_rekrutmen')->comment('FK to mst_alasan.kode');
            $table->dateTime('confirmed_at')->nullable()->after('kode_alasan_withdraw')
                ->comment('When status became confirmed_by_user (interview passed); never cleared');

            $table->foreign('kode_alasan_withdraw', 'FK_trn_candidate_kode_alasan_withdraw_to_alasan')
                ->references('kode')->on('mst_alasan')
                ->onUpdate('cascade');
        });

        Schema::create('trn_candidate_step', function (Blueprint $table) {
            $this->base($table);
            $table->comment('Recruitment steps chosen for a candidate');

            $table->id();
            $table->string('kode_candidate', 14)->comment('FK to trn_candidate.kode');
            $table->enum('tahapan', self::STEPS);
            $this->audit($table, 'trn_candidate_step');

            $table->unique(['kode_candidate', 'tahapan'], 'unique_trn_candidate_step_by_candidate_tahapan');
            $table->foreign('kode_candidate', 'FK_trn_candidate_step_kode_candidate_to_candidate')
                ->references('kode')->on('trn_candidate')
                ->onUpdate('cascade');
        });

        Schema::create('trn_technical_test', function (Blueprint $table) use ($hrMaster) {
            $this->base($table);
            $table->comment('Technical tests (assignments) of a candidate');

            $table->id();
            $table->string('kode_candidate', 14)->index('index_trn_technical_test_by_kode_candidate')->comment('FK to trn_candidate.kode');
            $table->text('deskripsi')->comment('Instructions for the candidate');
            $table->string('brief_url', 255)->nullable()->comment('Path on the technical_test disk (PDF or ZIP)');
            $table->dateTime('deadline');
            $table->string('nik_assessor', 10)->comment('Only this person may assess; FK to hr_master.mst_biodata.nik');
            $table->string('jawaban_url', 255)->nullable()->comment('Path of the candidate\'s .zip on the technical_test disk');
            $table->dateTime('submitted_at')->nullable()->comment('Time of the last upload');
            $table->unsignedTinyInteger('skor')->nullable()->comment('0..100');
            $table->text('catatan')->nullable();
            $table->dateTime('assessed_at')->nullable();
            $table->enum('status', ['assigned', 'submitted', 'passed', 'failed', 'cancelled'])
                ->default('assigned')->index('index_trn_technical_test_by_status');
            $this->audit($table, 'trn_technical_test');

            $table->foreign('kode_candidate', 'FK_trn_technical_test_kode_candidate_to_candidate')
                ->references('kode')->on('trn_candidate')
                ->onUpdate('cascade');
            $table->foreign('nik_assessor', 'FK_trn_technical_test_nik_assessor_to_biodata')
                ->references('nik')->on("{$hrMaster}.mst_biodata")
                ->onUpdate('cascade');
        });

        // existing candidates: the interview was their only step
        $now = now(resolve('app_timezone'))->format('Y-m-d H:i:s');
        DB::table('trn_candidate_step')->insertUsing(
            ['kode_candidate', 'tahapan', 'created_at', 'updated_at'],
            DB::table('trn_candidate')->selectRaw("kode, 'interview', ?, ?", [$now, $now])
        );
        DB::table('trn_candidate')->where('status', 'released')->update(['status_rekrutmen' => 'failed']);
        DB::table('trn_candidate')->where('status', 'confirmed_by_user')
            ->update(['status_rekrutmen' => 'completed', 'confirmed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_technical_test');
        Schema::dropIfExists('trn_candidate_step');

        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropForeign('FK_trn_candidate_kode_alasan_withdraw_to_alasan');
            $table->dropIndex('index_trn_candidate_by_status_rekrutmen');
            $table->dropColumn(['status_rekrutmen', 'kode_alasan_withdraw', 'confirmed_at']);
        });
    }
};
