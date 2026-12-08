<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The kind of hire moves from the vacancy to the PTK: the hiring manager picks it on the PTK form, and the vacancy reads
 * it from there (docs/superpowers/specs/2026-10-20-ptk-form-fields-design.md). Values HR already chose when posting are
 * copied to their PTK (only where the PTK has none yet), then the vacancy's column is dropped.
 * Needs 2026_10_20_000007_add_form_fields_to_trn_talent_request (the PTK column).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('UPDATE trn_talent_request r JOIN trn_job_vacancy v ON v.kode_talent_request = r.kode
            SET r.kode_tipe_karyawan = v.kode_tipe_karyawan
            WHERE r.kode_tipe_karyawan IS NULL AND v.kode_tipe_karyawan IS NOT NULL');

        Schema::table('trn_job_vacancy', function (Blueprint $table) {
            $table->dropForeign('FK_trn_job_vacancy_kode_tipe_karyawan_to_tipe_karyawan');
            $table->dropColumn('kode_tipe_karyawan');
        });
    }

    public function down(): void
    {
        Schema::table('trn_job_vacancy', function (Blueprint $table) {
            $table->string('kode_tipe_karyawan', 5)->nullable()->after('kode_perusahaan')
                ->comment('Kind of hire, FK to hr_master.mst_tipe_karyawan.kode; required when posting');

            $hrMaster = config('database.connections.hr_master_2026.database');
            $table->foreign('kode_tipe_karyawan', 'FK_trn_job_vacancy_kode_tipe_karyawan_to_tipe_karyawan')
                ->references('kode')->on("{$hrMaster}.mst_tipe_karyawan")
                ->onUpdate('cascade');
        });

        DB::statement('UPDATE trn_job_vacancy v JOIN trn_talent_request r ON r.kode = v.kode_talent_request
            SET v.kode_tipe_karyawan = r.kode_tipe_karyawan
            WHERE v.posted_at IS NOT NULL');
    }
};
