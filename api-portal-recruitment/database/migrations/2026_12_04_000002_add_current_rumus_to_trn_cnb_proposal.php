<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The user, 2026-12-04: the CURRENT column's tax, Jamsostek (JHT + JP) and BPJS Kesehatan may be worked out by the formulas instead of
 * taken from the candidate's C&B form (toggles; per candidate as koreksi aksi rumus). A version keeps the toggles it was calculated
 * with, so a duplicate or a re-save works it out the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_cnb_proposal', function (Blueprint $table) {
            $table->string('current_rumus', 50)->nullable()->after('tanggal_berlaku')
                ->comment('CURRENT deductions worked out by the formulas: pajak, jamsostek, bpjs_kes (comma separated); NULL = as filled');
        });
    }

    public function down(): void
    {
        Schema::table('trn_cnb_proposal', function (Blueprint $table) {
            $table->dropColumn('current_rumus');
        });
    }
};
