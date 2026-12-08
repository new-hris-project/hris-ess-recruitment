<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * email_status gets `queued` (spec 2026-10-26-email-queue-design.md): the email of the entry waits in the queue. Raw SQL because
 * Laravel cannot change an enum column without doctrine/dbal.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE trn_candidate_history MODIFY email_status ENUM('queued', 'sent', 'failed') NULL
            COMMENT 'Email to the candidate for this entry: queued, sent, failed, or NULL when the event sends none'");
    }

    public function down(): void
    {
        DB::statement("UPDATE trn_candidate_history SET email_status = NULL WHERE email_status = 'queued'");
        DB::statement("ALTER TABLE trn_candidate_history MODIFY email_status ENUM('sent', 'failed') NULL
            COMMENT 'Email to the candidate for this entry: sent, failed, or NULL when the event sends none'");
    }
};
