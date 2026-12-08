<?php

use App\Models\MstRecruitmentTemplateModel;
use App\Support\CandidateProcessSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The template a candidate was picked with (the user's call, 2026-10-30: a template edit reaches the candidates still in process
 * who use it; CandidateProcessSync). Filled from the Picked history entry ("Process: {nama} ({kode})"); then the candidates in
 * process follow their template as it is now.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('trn_candidate', 'kode_recruitment_template')) {
            Schema::table('trn_candidate', function (Blueprint $table) {
                $table->string('kode_recruitment_template', 10)->nullable()->after('kode_talent_request')->index();
            });
        }

        $picked = DB::table('trn_candidate_history')->where('aksi', 'picked')->whereNotNull('catatan')
            ->orderBy('id')->get(['kode_candidate', 'catatan']);
        foreach ($picked as $row) {
            if (!preg_match('/\((RTP\d+)\)\s*$/', $row->catatan, $m)) continue;
            DB::table('trn_candidate')->where('kode', $row->kode_candidate)->whereNull('kode_recruitment_template')
                ->update(['kode_recruitment_template' => $m[1]]);
        }

        foreach (MstRecruitmentTemplateModel::all() as $template) {
            CandidateProcessSync::template($template, null);
        }
    }

    public function down(): void
    {
        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropIndex(['kode_recruitment_template']);
            $table->dropColumn('kode_recruitment_template');
        });
    }
};
