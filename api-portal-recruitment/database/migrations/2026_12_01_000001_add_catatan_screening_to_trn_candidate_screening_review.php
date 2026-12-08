<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UAT 2026-12-01: the recruiter's screening notes, written (required) when confirming the CV. Internal: only the recruiter who wrote
 * them and the Recruitment Asst. Manager / Manager (approve_screening) see them; never the PTK users in MSS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate_screening_review', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_candidate_screening_review', 'catatan_screening')) {
                $table->text('catatan_screening')->nullable()->after('status')->comment("The recruiter's screening notes (internal, not for MSS)");
            }
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate_screening_review', fn(Blueprint $table) => $table->dropColumn('catatan_screening'));
    }
};
