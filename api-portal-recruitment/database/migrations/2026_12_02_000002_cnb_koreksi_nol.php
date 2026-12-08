<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * UAT 2026-12-02: payroll may set an "other" line of the C&B proposal to 0 (aksi nol) instead of leaving it off: the line stays on the
 * sheet with proposal 0; to pay it, payroll moves it to a component that has a payroll code. Additive (one more enum value).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE trn_cnb_proposal_koreksi MODIFY aksi ENUM('pindah','ubah','abaikan','nol') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM trn_cnb_proposal_koreksi WHERE aksi = 'nol'");
        DB::statement("ALTER TABLE trn_cnb_proposal_koreksi MODIFY aksi ENUM('pindah','ubah','abaikan') NOT NULL");
    }
};
