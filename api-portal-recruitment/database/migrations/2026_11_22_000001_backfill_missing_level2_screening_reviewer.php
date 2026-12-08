<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pending screening reviews that have no approval 2 (the PTK's last approver was not one of their users, so nobody could approve
 * them). The highest approver among their users becomes approval 2, like TalentRequest::screeningLevels() now does. Ended
 * reviews are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $reviews = DB::table('trn_candidate_screening_review')->where('status', 'pending')->get(['id', 'kode_talent_request']);
        foreach ($reviews as $review) {
            if (DB::table('trn_candidate_screening_reviewer')->where('id_review', $review->id)->where('level', 2)->exists()) continue;

            $niks = DB::table('trn_candidate_screening_reviewer')->where('id_review', $review->id)->pluck('nik')->all();
            $top = null;
            foreach (DB::table('trn_talent_request_approver')->where('kode_talent_request', $review->kode_talent_request)->orderByDesc('id')->pluck('nik') as $nik) {
                if (in_array(trim((string) $nik), $niks, true)) {
                    $top = trim((string) $nik);
                    break;
                }
            }
            if ($top !== null) {
                DB::table('trn_candidate_screening_reviewer')->where('id_review', $review->id)->where('nik', $top)->update(['level' => 2]);
            }
        }
    }

    public function down(): void
    {
        // not reversible: the previous levels are not kept
    }
};
