<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The candidate's job level, picked by payroll on the offering page together with the company and payroll location (the C&B
 * proposal sheet only shows them). trn_cnb_proposal.kode_tingkat_jabatan keeps the value each version was made with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->string('kode_tingkat_jabatan', 10)->nullable()->after('kode_lokasi_payroll')
                ->comment('Job level picked on the offering page (hr_master.mst_tingkat_jabatan.kode)');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropColumn('kode_tingkat_jabatan');
        });
    }
};
