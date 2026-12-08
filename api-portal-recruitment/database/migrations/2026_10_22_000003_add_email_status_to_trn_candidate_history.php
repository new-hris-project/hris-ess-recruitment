<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the email of a timeline entry reached the mail server (spec 2026-10-22-candidate-event-emails-design.md). Only the
 * events that email the candidate get a value; it is written after the action's transaction committed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate_history', function (Blueprint $table) {
            $table->enum('email_status', ['sent', 'failed'])->nullable()->after('id_referensi')
                ->comment('Email to the candidate for this entry: sent, failed, or NULL when the event sends none');
            $table->string('email_error', 255)->nullable()->after('email_status')->comment('Why the email failed (short)');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate_history', function (Blueprint $table) {
            $table->dropColumn(['email_status', 'email_error']);
        });
    }
};
