<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who fills an interview form (the user's call, 2026-10-28). The recruiter picks the users of a session (colleagues, the
 * superior, a division representative) and one of them fills the user form; the PTK's recruiter joins as the HR interviewer
 * and fills the HR form in HRIS. Only interviewers with pengisi_form = 1 get the criteria as scores; the other users are only
 * invited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_interview_interviewer', function (Blueprint $table) {
            $table->boolean('pengisi_form')->default(false)->after('peran');
        });
    }

    public function down(): void
    {
        Schema::table('trn_interview_interviewer', function (Blueprint $table) {
            $table->dropColumn('pengisi_form');
        });
    }
};
