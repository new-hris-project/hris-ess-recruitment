<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The recruiter hands the onboarding to payroll (UAT 2026-11-26): the recruiter types the recruitment costs (0 when nothing was
 * spent) and submits them; payroll then fills the HRIS data and passes (Pass = send to HRIS). Pass waits for cost_submitted_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_onboarding', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_onboarding', 'cost_submitted_at')) $table->dateTime('cost_submitted_at')->nullable()->after('spt18');
            if (!Schema::hasColumn('trn_onboarding', 'cost_submitted_by')) $table->string('cost_submitted_by', 10)->nullable()->after('cost_submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('trn_onboarding', fn(Blueprint $table) => $table->dropColumn(['cost_submitted_at', 'cost_submitted_by']));
    }
};
