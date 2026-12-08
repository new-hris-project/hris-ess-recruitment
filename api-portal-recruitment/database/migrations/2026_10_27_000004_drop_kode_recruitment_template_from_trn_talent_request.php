<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * trn_talent_request.kode_recruitment_template is dropped (the user's call, 2026-10-27): a PTK has no template of its own. When HR
 * picks a candidate, the template of the PTK's recruiter now (else the default, MstRecruitmentTemplateModel::forRecruiter) is copied
 * into the candidate's process, which stays fixed from then on. down() brings the column back empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('trn_talent_request', 'kode_recruitment_template')) {
            Schema::table('trn_talent_request', function (Blueprint $table) {
                $table->dropForeign('FK_trn_talent_request_to_recruitment_template');
                $table->dropColumn('kode_recruitment_template');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('trn_talent_request', 'kode_recruitment_template')) {
            Schema::table('trn_talent_request', function (Blueprint $table) {
                $table->string('kode_recruitment_template', 10)->nullable()->after('id_struktur_organisasi_detail')
                    ->comment('Template the PTK got when filed (FK to mst_recruitment_template.kode); never changes');
                $table->foreign('kode_recruitment_template', 'FK_trn_talent_request_to_recruitment_template')
                    ->references('kode')->on('mst_recruitment_template')
                    ->onUpdate('cascade');
            });
        }
    }
};
