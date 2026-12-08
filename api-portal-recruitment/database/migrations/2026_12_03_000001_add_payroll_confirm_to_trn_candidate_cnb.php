<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UAT 2026-12-03: the C&B form is confirmed twice, in order: the recruiter first (trn_candidate_form.keputusan = confirmed), then
 * payroll (these columns). A C&B proposal version can only be made once payroll confirmed. Payroll edits the form between the two
 * confirmations and may take its own confirmation back to edit again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate_cnb', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_candidate_cnb', 'payroll_confirmed_by')) {
                $table->string('payroll_confirmed_by', 20)->nullable()->after('submitted_at')->comment('NIK of payroll who confirmed the C&B form after the recruiter');
            }
            if (!Schema::hasColumn('trn_candidate_cnb', 'payroll_confirmed_at')) {
                $table->dateTime('payroll_confirmed_at')->nullable()->after('payroll_confirmed_by')->comment('When payroll confirmed the C&B form; null = waiting for payroll');
            }
        });
        // forms confirmed before that already have a C&B proposal: payroll worked on them, so they count as confirmed by payroll
        DB::statement(<<<'SQL'
            UPDATE trn_candidate_cnb cnb
            JOIN trn_candidate_form f ON f.kode_candidate = cnb.kode_candidate AND f.jenis_form = 'cnb_form' AND f.keputusan = 'confirmed'
            SET cnb.payroll_confirmed_by = f.reviewed_by, cnb.payroll_confirmed_at = f.reviewed_at
            WHERE cnb.payroll_confirmed_at IS NULL
              AND EXISTS (SELECT 1 FROM trn_cnb_proposal p WHERE p.kode_candidate = cnb.kode_candidate)
            SQL);
    }

    public function down(): void
    {
        Schema::table('trn_candidate_cnb', fn(Blueprint $table) => $table->dropColumn(['payroll_confirmed_by', 'payroll_confirmed_at']));
    }
};
