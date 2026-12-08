<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The user, 2026-12-04: payroll may switch a formula row of the C&B proposal (e.g. THR = I01+I31) to "Current dari rumus": its Current
 * and Expected become the sum of the formula codes' Current / Expected instead of what the candidate wrote (aksi rumus, kode_field
 * "#<kode>", sisi semua). Off = the row is deleted. Additive (one more enum value).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE trn_cnb_proposal_koreksi MODIFY aksi ENUM('pindah','ubah','abaikan','nol','rumus') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM trn_cnb_proposal_koreksi WHERE aksi = 'rumus'");
        DB::statement("ALTER TABLE trn_cnb_proposal_koreksi MODIFY aksi ENUM('pindah','ubah','abaikan','nol') NOT NULL");
    }
};
