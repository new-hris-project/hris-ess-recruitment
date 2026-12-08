<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The kind of hire a vacancy is for (permanent, contract, probation, trainee, intern...), chosen by HR when posting. It is
 * the employee type master hr_master.mst_tipe_karyawan, the same one the offering uses. Nullable: the row exists from the
 * moment a recruiter is assigned, before the vacancy is posted (the application requires it at posting).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_job_vacancy', function (Blueprint $table) {
            $table->string('kode_tipe_karyawan', 5)->nullable()->after('kode_perusahaan')
                ->comment('Kind of hire, FK to hr_master.mst_tipe_karyawan.kode; required when posting');

            $hrMaster = config('database.connections.hr_master_2026.database');
            $table->foreign('kode_tipe_karyawan', 'FK_trn_job_vacancy_kode_tipe_karyawan_to_tipe_karyawan')
                ->references('kode')->on("{$hrMaster}.mst_tipe_karyawan")
                ->onUpdate('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('trn_job_vacancy', function (Blueprint $table) {
            $table->dropForeign('FK_trn_job_vacancy_kode_tipe_karyawan_to_tipe_karyawan');
            $table->dropColumn('kode_tipe_karyawan');
        });
    }
};
