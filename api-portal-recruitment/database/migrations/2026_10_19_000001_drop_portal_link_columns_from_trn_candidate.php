<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal 2 now uses the candidate login (api-recruitment-login, trn_candidate_account), so the secret link's token and
 * expiry go. portal_submitted_at stays: the profile form is still read-only after submit.
 * down() brings the columns back empty (old links are not restored).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropUnique('unique_trn_candidate_by_portal_token');
            $table->dropColumn(['portal_token', 'portal_expired_at']);
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->char('portal_token', 64)->nullable()->after('active')
                ->unique('unique_trn_candidate_by_portal_token')->comment('SHA-256 of the Portal 2 link token');
            $table->dateTime('portal_expired_at')->nullable()->after('portal_token')->comment('The link stops working after this');
        });
    }
};
