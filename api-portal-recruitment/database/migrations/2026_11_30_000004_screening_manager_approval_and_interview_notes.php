<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UAT 2026-11-30:
 * - Screening: after HR's Confirm the CV waits for the Recruitment Asst. Manager / Manager (holders of
 *   hris_web.recruitment.recruitment_process.approve_screening) before it goes to the PTK users in MSS. The review is
 *   `waiting_manager` (no user rows yet) → approved by the manager: `pending` for the users (released_at) / rejected by the
 *   manager: `rejected_manager` (manager_alasan; HR may send it again or Fail).
 * - Interview: a note from the recruiter to the candidate, shown under the schedule in the invitation email.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE trn_candidate_screening_review MODIFY status ENUM('waiting_manager','rejected_manager','pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending'");
        Schema::table('trn_candidate_screening_review', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_candidate_screening_review', 'released_at')) {
                $table->dateTime('released_at')->nullable()->after('status')->comment('Sent to the PTK users (after the manager approved)');
                $table->string('manager_by', 20)->nullable()->after('released_at');
                $table->dateTime('manager_at')->nullable()->after('manager_by');
                $table->string('manager_alasan', 1000)->nullable()->after('manager_at');
            }
        });
        // reviews opened before went to the users at once
        DB::table('trn_candidate_screening_review')->whereNull('released_at')->whereNotIn('status', ['waiting_manager', 'rejected_manager'])
            ->update(['released_at' => DB::raw('created_at')]);

        Schema::table('trn_interview', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_interview', 'catatan_kandidat')) {
                $table->text('catatan_kandidat')->nullable()->after('link')->comment('Recruiter note to the candidate, in the invitation email');
            }
        });
    }

    public function down(): void
    {
        Schema::table('trn_interview', fn(Blueprint $table) => $table->dropColumn('catatan_kandidat'));
        Schema::table('trn_candidate_screening_review', fn(Blueprint $table) => $table->dropColumn(['released_at', 'manager_by', 'manager_at', 'manager_alasan']));
        DB::table('trn_candidate_screening_review')->whereIn('status', ['waiting_manager', 'rejected_manager'])->update(['status' => 'cancelled']);
        DB::statement("ALTER TABLE trn_candidate_screening_review MODIFY status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending'");
    }
};
