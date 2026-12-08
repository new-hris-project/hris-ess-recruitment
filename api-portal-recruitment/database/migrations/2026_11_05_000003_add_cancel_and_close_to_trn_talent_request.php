<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * trn_talent_request: the recruiter's cancel and the close (spec 2026-11-05-ptk-cancel-and-close-design.md). A cancel keeps using
 * canceled_at / canceled_by, which ESS reads; its reason tells it from an approver's rejection in MSS, which has none. closed_at is set
 * when a candidate's onboarding is posted and cleared when that onboarding fails. PTKs closed before this column are found by aktif = 0
 * (only the onboarding's posting sets it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->string('kode_alasan_cancel', 10)->nullable()->comment('mst_alasan.kode, the recruiter\'s reason; null when an approver rejected it in MSS');
            $table->text('catatan_cancel')->nullable()->comment('The recruiter\'s note on the cancel');
            $table->dateTime('closed_at')->nullable()->comment('A candidate\'s onboarding was posted; cleared when it fails');
        });

        DB::table('trn_talent_request')->where('aktif', 0)->whereNull('canceled_at')->update(['closed_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->dropColumn(['kode_alasan_cancel', 'catatan_cancel', 'closed_at']);
        });
    }
};
