<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The offer letter version points at the C&B proposal version it was submitted with (spec 2026-11-12-cnb-proposal-versions-design.md).
 * Set only by submit; null while the letter is a draft. A C&B proposal version that any letter version points at is locked.
 * Run after 2026_11_12_000002 (the table it points at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_offering_proposal', function (Blueprint $table) {
            $table->unsignedBigInteger('id_cnb_proposal')->nullable()->after('id_offering')
                ->comment('The C&B proposal version submitted with this letter version (set by submit)');
            $table->foreign('id_cnb_proposal', 'FK_trn_offering_proposal_to_cnb_proposal')->references('id')->on('trn_cnb_proposal')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trn_offering_proposal', function (Blueprint $table) {
            $table->dropForeign('FK_trn_offering_proposal_to_cnb_proposal');
            $table->dropColumn('id_cnb_proposal');
        });
    }
};
