<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marks an applicant HR saved to the talent pool without picking it (POST /applied-candidates/{kode}/to-pool), so the
 * Shortlisted tab can leave it out. NULL = not saved to the pool. Additive only (the dummy DB is shared with the deployed server).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_applied_candidate', function (Blueprint $table) {
            $table->string('kode_talent_pool', 14)->nullable()->after('status')
                ->comment('Talent pool row HR saved this applicant to, FK to trn_talent_pool.id; NULL = not saved to the pool');
            $table->foreign('kode_talent_pool', 'FK_trn_applied_candidate_to_talent_pool')
                ->references('id')->on('trn_talent_pool')->onUpdate('cascade');
        });
    }

    public function down(): void
    {
        Schema::table('trn_applied_candidate', function (Blueprint $table) {
            $table->dropForeign('FK_trn_applied_candidate_to_talent_pool');
            $table->dropColumn('kode_talent_pool');
        });
    }
};
