<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verification of a PTK between the superiors (MSS) and OD, for the locations listed in HRIS (Recruitment > Configuration > PTK
 * Verification). Same change as api-employee-self-service database/sql/2026_12_17_ptk_verifikasi.sql (either one; both can run).
 * - verified_required: decided when the PTK is made; older PTKs stay 0
 * - verified_status: null = not decided, verified, rejected (a reject also cancels the PTK); verified_by = the NIK who decided
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('trn_talent_request', 'verified_required')) return;

        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->boolean('verified_required')->default(false)->after('jumlah_approver');
            $table->string('verified_status', 10)->nullable()->after('verified_required');
            $table->dateTime('verified_at')->nullable()->after('verified_status');
            $table->string('verified_by', 20)->nullable()->after('verified_at');
            $table->text('verified_catatan')->nullable()->after('verified_by');
        });
    }

    public function down(): void
    {
        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->dropColumn(['verified_required', 'verified_status', 'verified_at', 'verified_by', 'verified_catatan']);
        });
    }
};
