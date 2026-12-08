<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UAT 2026-12-02: the screening notes start at Prescreen (optional) and stay editable on the screening step until the recruiter
 * confirms; the Confirm copies them to the review (trn_candidate_screening_review.catatan_screening), which the Shortlist reads.
 * One row per candidate (trn_candidate.kode_applied_candidate is unique), so the notes live on the applicant. Internal: never
 * sent to MSS, the portal or by email.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_applied_candidate', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_applied_candidate', 'catatan_screening')) {
                $table->text('catatan_screening')->nullable()->after('status')->comment("The recruiter's screening notes from Prescreen to the screening Confirm (internal)");
            }
        });
        // candidates confirmed before: their notes from the latest review that has some (a sent-back CV keeps them to edit)
        DB::statement(<<<'SQL'
            UPDATE trn_applied_candidate a
            JOIN trn_candidate c ON c.kode_applied_candidate = a.kode
            JOIN trn_candidate_screening_review r ON r.id = (
                SELECT MAX(r2.id) FROM trn_candidate_screening_review r2
                WHERE r2.kode_candidate = c.kode AND r2.catatan_screening IS NOT NULL
            )
            SET a.catatan_screening = r.catatan_screening
            WHERE a.catatan_screening IS NULL
            SQL);
    }

    public function down(): void
    {
        Schema::table('trn_applied_candidate', fn(Blueprint $table) => $table->dropColumn('catatan_screening'));
    }
};
