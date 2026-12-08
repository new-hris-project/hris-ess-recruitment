<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C&B proposal header (spec docs/superpowers/specs/2026-11-18-cnb-proposal-sheet-redesign-design.md):
 * - trn_candidate.kode_lokasi_payroll: the payroll location payroll picks with the company at offering (a row of the company's
 *   hr_transaksi.trn_detail_perusahaan). With the company and the PTK's employee type it picks the PPh template.
 * - trn_cnb_proposal.kode_tingkat_jabatan: the job level chosen on the proposal; the offer letter is pre-filled from it.
 * Additive only: the API already deployed on the same database keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->string('kode_lokasi_payroll', 30)->nullable()->after('kode_perusahaan')
                ->comment('Payroll location (hr_transaksi.trn_detail_perusahaan.kode_lokasi of kode_perusahaan), picked on the C&B proposal');
        });
        Schema::table('trn_cnb_proposal', function (Blueprint $table) {
            $table->string('kode_tingkat_jabatan', 10)->nullable()->after('kode_tipe_ptkp')
                ->comment('Job level chosen on the proposal (hr_master.mst_tingkat_jabatan.kode)');
        });
    }

    public function down(): void
    {
        Schema::table('trn_cnb_proposal', function (Blueprint $table) {
            $table->dropColumn('kode_tingkat_jabatan');
        });
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropColumn('kode_lokasi_payroll');
        });
    }
};
