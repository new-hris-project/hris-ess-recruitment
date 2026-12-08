<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A family member's marital status, which HRIS's new-employee form requires (spec 2026-10-25-profile-fields-for-hris-design.md,
 * decision 15). Same codes as trn_candidate_detail.kode_status_pernikahan (hr_master mst_status_pernikahan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate_family', function (Blueprint $table) {
            $table->string('kode_status_pernikahan', 20)->nullable()->after('jenis_kelamin')
                ->comment('hr_master.mst_status_pernikahan.kode; set to SP001 (Nikah) by the API for suami/istri');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate_family', function (Blueprint $table) {
            $table->dropColumn('kode_status_pernikahan');
        });
    }
};
