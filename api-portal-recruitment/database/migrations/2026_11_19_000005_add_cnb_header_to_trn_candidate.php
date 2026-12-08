<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Everything a C&B proposal is made for is picked by payroll on the offering page and kept on the candidate (the proposal sheet has
 * no choices left): the salary template, the join date (the proposal's effective date) and the PTKP status. BPJS TK and Kesehatan
 * are not picked: they follow the payroll mappings (mst_bpjs_tk_detail, mst_bpjs_kes_detail).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->string('kode_template_gaji', 10)->nullable()->after('kode_tingkat_jabatan')->comment('Salary template picked on the offering page (payroll.mst_template_gaji.kode)');
            $table->date('tanggal_bergabung')->nullable()->after('kode_template_gaji')->comment('Join date picked on the offering page (the C&B proposal\'s effective date)');
            $table->string('kode_tipe_ptkp', 5)->nullable()->after('tanggal_bergabung')->comment('PTKP status picked on the offering page (hr_master.mst_tipe_ptkp.kode)');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropColumn(['kode_template_gaji', 'tanggal_bergabung', 'kode_tipe_ptkp']);
        });
    }
};
