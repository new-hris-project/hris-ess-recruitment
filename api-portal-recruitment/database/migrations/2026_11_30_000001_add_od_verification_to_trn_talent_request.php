<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * OD verification of a PTK (UAT 2026-11-30): once every approver in MSS approved, OD (holders of
 * hris_web.recruitment.recruitment_employee_request.od_verify) verifies or rejects the PTK before a recruiter can be assigned.
 * - od_status: null = not decided yet, verified, rejected (a reject also cancels the PTK: canceled_at / canceled_by)
 * - od_at / od_by: when and by whom; od_catatan: OD's note (required on a reject)
 * PTKs already approved, posted or closed count as verified by the dummy OD user (2099300010, the user's call 2026-11-30).
 */
return new class extends Migration
{
    private const BACKFILL_NIK = '2099300010';

    public function up(): void
    {
        Schema::table('trn_talent_request', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_talent_request', 'od_status')) {
                $table->string('od_status', 10)->nullable()->after('jumlah_approver');
                $table->dateTime('od_at')->nullable()->after('od_status');
                $table->string('od_by', 20)->nullable()->after('od_at');
                $table->text('od_catatan')->nullable()->after('od_by');
            }
        });

        // approved in MSS and not cancelled (the same counting as TalentRequest::statusSql)
        $approved = 'SELECT COUNT(*) FROM trn_talent_request_approver ap WHERE ap.kode_talent_request = r.kode AND ap.approved_at IS NOT NULL';
        $all = 'SELECT COUNT(*) FROM trn_talent_request_approver apr WHERE apr.kode_talent_request = r.kode';
        DB::table('trn_talent_request as r')
            ->whereNull('r.od_status')
            ->whereNull('r.canceled_at')
            ->whereRaw("($approved) >= COALESCE(r.jumlah_approver, GREATEST(1, LEAST(2, ($all))))")
            ->update(['r.od_status' => 'verified', 'r.od_at' => now(config('app.timezone')), 'r.od_by' => self::BACKFILL_NIK]);
    }

    public function down(): void
    {
        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->dropColumn(['od_status', 'od_at', 'od_by', 'od_catatan']);
        });
    }
};
