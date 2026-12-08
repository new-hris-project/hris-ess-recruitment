<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 1. Applicant kode becomes ACAND + YYYYMM + 4 digits (15 characters), so it no longer clashes with trn_candidate's
 *    CAND... kode. Existing CAND... rows are renamed.
 * 2. status only tracks the applicant funnel: applied -> shortlisted. The HR pipeline (reviewed_by_hr,
 *    waiting_user_review, confirmed_by_user, ...) lives on trn_candidate. Rows still on a removed status go back to
 *    applied before the enum is narrowed.
 * Nothing references trn_applied_candidate.kode yet, so the key can be widened and renamed freely.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE trn_applied_candidate MODIFY kode VARCHAR(15) NOT NULL COMMENT 'ACAND + YYYYMM + 4-digit monthly counter, e.g. ACAND2026100001'");
        DB::statement("UPDATE trn_applied_candidate SET kode = CONCAT('A', kode) WHERE kode LIKE 'CAND%'");

        DB::statement("UPDATE trn_applied_candidate SET status = 'applied' WHERE status IN ('reviewed_by_hr', 'confirmed_by_user')");
        DB::statement("ALTER TABLE trn_applied_candidate MODIFY status ENUM('applied', 'shortlisted') NOT NULL DEFAULT 'applied'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE trn_applied_candidate MODIFY status ENUM('applied', 'reviewed_by_hr', 'confirmed_by_user') NOT NULL DEFAULT 'applied'");

        DB::statement("UPDATE trn_applied_candidate SET kode = SUBSTRING(kode, 2) WHERE kode LIKE 'ACAND%'");
        DB::statement("ALTER TABLE trn_applied_candidate MODIFY kode VARCHAR(14) NOT NULL COMMENT 'CAND + YYYYMM + 4-digit monthly counter, e.g. CAND2026100001'");
    }
};
