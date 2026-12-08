<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UAT 2026-11-30: the C&B form asks for two pay slips, one per month: `urutan` 1 = the latest month, 2 = the month before, both
 * required unless a fresh graduate. Existing slips get slot 1 and 2 by upload order per form; a third one keeps no slot (listed,
 * not counted).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate_cnb_payslip', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_candidate_cnb_payslip', 'urutan')) {
                $table->unsignedTinyInteger('urutan')->nullable()->after('id_candidate_cnb')->comment('1 = the latest month, 2 = the month before');
            }
        });
        foreach (DB::table('trn_candidate_cnb_payslip')->whereNull('urutan')->orderBy('id_candidate_cnb')->orderBy('file_uploaded_at')->orderBy('id')
            ->get(['id', 'id_candidate_cnb'])->groupBy('id_candidate_cnb') as $rows) {
            $taken = DB::table('trn_candidate_cnb_payslip')->where('id_candidate_cnb', $rows->first()->id_candidate_cnb)->whereNotNull('urutan')->pluck('urutan')->all();
            $free = array_values(array_diff([1, 2], $taken));
            foreach ($rows->values() as $i => $row) {
                if (!isset($free[$i])) break;
                DB::table('trn_candidate_cnb_payslip')->where('id', $row->id)->update(['urutan' => $free[$i]]);
            }
        }
        Schema::table('trn_candidate_cnb_payslip', function (Blueprint $table) {
            $table->unique(['id_candidate_cnb', 'urutan'], 'UQ_cnb_payslip_slot');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate_cnb_payslip', function (Blueprint $table) {
            $table->dropUnique('UQ_cnb_payslip_slot');
            $table->dropColumn('urutan');
        });
    }
};
