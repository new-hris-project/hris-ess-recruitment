<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal 2: the candidate fills in their own details through a secret link HR generates.
 * Only the SHA-256 hash of the link's token is stored; a new link replaces the old one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->char('portal_token', 64)->nullable()->after('active')
                ->unique('unique_trn_candidate_by_portal_token')->comment('SHA-256 of the Portal 2 link token');
            $table->dateTime('portal_expired_at')->nullable()->after('portal_token')->comment('The link stops working after this');
            $table->dateTime('portal_submitted_at')->nullable()->after('portal_expired_at')->comment('Set when the candidate submits; the portal is read-only after');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropUnique('unique_trn_candidate_by_portal_token');
            $table->dropColumn(['portal_token', 'portal_expired_at', 'portal_submitted_at']);
        });
    }
};
