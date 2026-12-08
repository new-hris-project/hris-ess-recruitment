<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HR's working list. A row is created when HR picks a shortlisted applicant: the applicant is copied here (status reviewed_by_hr).
 * kode_talent_request has no FK yet (trn_talent_request does not exist in this database).
 * kode_domisili / kode_posisi / created_by / updated_by reference hr_master_2026 (cross-database FKs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_candidate', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Shortlisted candidates, worked on by HR');

            $table->string('kode', 14)->primary()->comment('CAND + YYYYMM + 4-digit monthly counter, e.g. CAND2026100001');
            $table->string('kode_applied_candidate', 15)->unique('unique_trn_candidate_by_kode_applied_candidate')->comment('Applicant this row was copied from');
            $table->string('kode_talent_request', 13)->nullable()->index('index_trn_candidate_by_kode_talent_request')->comment('trn_talent_request.kode (FK to be added later)');
            $table->string('nama_depan', 100);
            $table->string('nama_belakang', 100)->nullable();
            $table->string('no_hp', 20);
            $table->string('email', 100);
            $table->string('kode_domisili', 20)->comment('FK to hr_master.mst_provinsi.kode');
            $table->boolean('is_fresh_graduate')->default(false);
            $table->decimal('tahun_pengalaman', 4, 1)->default(0);
            $table->string('kode_posisi', 15)->nullable()->comment('FK to hr_master.mst_posisi.kode');
            $table->string('cv_url', 255)->nullable();
            $table->enum('status', ['reviewed_by_hr', 'waiting_user_review', 'confirmed_by_user', 'released'])
                ->default('reviewed_by_hr')->index('index_trn_candidate_by_status');
            $table->boolean('active')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            $hrMaster = config('database.connections.hr_master_2026.database');
            $table->foreign('kode_applied_candidate', 'FK_trn_candidate_kode_applied_candidate_to_applied_candidate')
                ->references('kode')->on('trn_applied_candidate')
                ->onUpdate('cascade');
            $table->foreign('kode_domisili', 'FK_trn_candidate_kode_domisili_to_provinsi')
                ->references('kode')->on("{$hrMaster}.mst_provinsi")
                ->onUpdate('cascade');
            $table->foreign('kode_posisi', 'FK_trn_candidate_kode_posisi_to_posisi')
                ->references('kode')->on("{$hrMaster}.mst_posisi")
                ->onUpdate('cascade');
            foreach (['created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_trn_candidate_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_candidate');
    }
};
