<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Drops the "candidate data" form (jenis_form candidate_data): everything it asked is already in the profile form and the
 * application form (the user's call, 2026-11-19). Its values live in trn_candidate / trn_candidate_detail / job experiences, which
 * the other forms keep using, so nothing the candidate filled in is lost. Removed: the form off every recruitment template step, off
 * every candidate's process, and the form itself from each form set (its sections, fields and options cascade).
 *
 * Not reversible: the form is gone from App\Enums\CandidateForm.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $db = DB::connection();
            $forms = $db->table('mst_recruitment_form')->where('jenis_form', 'candidate_data')->pluck('kode');

            $db->table('trn_candidate_form_answer')->whereIn('kode_form', $forms)->delete();
            $db->table('trn_candidate_form')->where('jenis_form', 'candidate_data')->delete();
            $db->table('mst_recruitment_template_step_form')->where('jenis_form', 'candidate_data')->delete();
            $db->table('mst_recruitment_form')->whereIn('kode', $forms)->delete();
        });
    }

    public function down(): void
    {
        // nothing to restore: the form no longer exists in the code
    }
};
