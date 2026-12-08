<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The candidate's company (the user's call, 2026-11-03): copied from the PTK when the candidate is picked (a replacement PTK
 * carries the company of the person replaced). A new hire's PTK has none: HR then picks it at the MCU, before the letter.
 * Once set it is fixed. Existing candidates get their PTK's (else its vacancy's) company.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('trn_candidate', 'kode_perusahaan')) return;

        $hrMaster = config('database.connections.hr_master_2026.database');
        Schema::table('trn_candidate', function (Blueprint $table) use ($hrMaster) {
            $table->string('kode_perusahaan', 5)->nullable()->after('kode_talent_request')
                ->comment("Company: the PTK's at pick, else picked by HR at the MCU; FK to hr_master.mst_perusahaan.kode");
            $table->foreign('kode_perusahaan', 'FK_trn_candidate_kode_perusahaan_to_perusahaan')
                ->references('kode')->on("{$hrMaster}.mst_perusahaan")
                ->onUpdate('cascade');
        });

        DB::statement('UPDATE trn_candidate c
            JOIN trn_talent_request r ON r.kode = c.kode_talent_request
            LEFT JOIN trn_job_vacancy v ON v.kode_talent_request = r.kode
            SET c.kode_perusahaan = COALESCE(r.kode_perusahaan, v.kode_perusahaan)
            WHERE c.kode_perusahaan IS NULL');
    }

    public function down(): void
    {
        if (!Schema::hasColumn('trn_candidate', 'kode_perusahaan')) return;

        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropForeign('FK_trn_candidate_kode_perusahaan_to_perusahaan');
            $table->dropColumn('kode_perusahaan');
        });
    }
};
