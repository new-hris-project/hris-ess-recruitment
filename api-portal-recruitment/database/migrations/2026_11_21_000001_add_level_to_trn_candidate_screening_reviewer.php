<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Approval levels of the screening review (spec 2026-11-21-screening-approval-levels-design.md): approval 2 = the top PTK
 * approver, approval 1 = the others. Each reviewer keeps their own decision; the review ends on a level 2 approve or any reject.
 * Old reviews are backfilled: the last approver row of the PTK is level 2, everyone else level 1, a lone user is level 2.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('trn_candidate_screening_reviewer', 'level')) return;

        Schema::table('trn_candidate_screening_reviewer', function (Blueprint $table) {
            $table->unsignedTinyInteger('level')->default(1)->after('peran')->comment('1 = approval 1, 2 = approval 2 (the top one)');
            $table->enum('keputusan', ['approved', 'rejected'])->nullable()->after('level')->comment("This user's own decision");
            $table->dateTime('diputuskan_at')->nullable()->after('keputusan');
        });

        // backfill: per review, the reviewer whose NIK is the PTK's last approver row (else the only reviewer) is level 2
        $reviews = DB::table('trn_candidate_screening_review')->get(['id', 'kode_talent_request', 'status', 'diputuskan_by', 'diputuskan_at']);
        foreach ($reviews as $review) {
            $niks = DB::table('trn_candidate_screening_reviewer')->where('id_review', $review->id)->orderBy('id')->pluck('nik')->all();
            $top = DB::table('trn_talent_request_approver')->where('kode_talent_request', $review->kode_talent_request)->orderByDesc('id')->value('nik');
            if (!in_array($top, $niks, true)) $top = count($niks) === 1 ? $niks[0] : null;
            if ($top !== null) {
                DB::table('trn_candidate_screening_reviewer')->where('id_review', $review->id)->where('nik', $top)->update(['level' => 2]);
            }
            if ($review->diputuskan_by && in_array($review->status, ['approved', 'rejected'], true)) {
                DB::table('trn_candidate_screening_reviewer')->where('id_review', $review->id)->where('nik', $review->diputuskan_by)
                    ->update(['keputusan' => $review->status, 'diputuskan_at' => $review->diputuskan_at]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('trn_candidate_screening_reviewer', function (Blueprint $table) {
            $table->dropColumn(['level', 'keputusan', 'diputuskan_at']);
        });
    }
};
