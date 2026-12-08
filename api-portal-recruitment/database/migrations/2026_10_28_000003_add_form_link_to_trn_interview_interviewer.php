<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The user form is filled through a link, without login (the user's call, 2026-10-28): web-career /interview-form/{token}. The
 * chosen user (pengisi_form) gets a random token in the invitation email; the page asks their NIK first, the form is submitted
 * once (final) and the link works until 7 days after the interview starts.
 * - form_token_hash: sha256 of the token, to find the interviewer (the token itself is never stored in plain text)
 * - form_token: the token encrypted with APP_KEY, so the queued email can put the current link in
 * - form_submitted_at / _ip / _ua: when and from where the form was submitted; set = final
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_interview_interviewer', function (Blueprint $table) {
            $table->char('form_token_hash', 64)->nullable()->unique()->after('pengisi_form');
            $table->text('form_token')->nullable()->after('form_token_hash');
            $table->dateTime('form_submitted_at')->nullable()->after('form_token');
            $table->string('form_submit_ip', 45)->nullable()->after('form_submitted_at');
            $table->string('form_submit_ua', 255)->nullable()->after('form_submit_ip');
        });
    }

    public function down(): void
    {
        Schema::table('trn_interview_interviewer', function (Blueprint $table) {
            $table->dropUnique(['form_token_hash']);
            $table->dropColumn(['form_token_hash', 'form_token', 'form_submitted_at', 'form_submit_ip', 'form_submit_ua']);
        });
    }
};
