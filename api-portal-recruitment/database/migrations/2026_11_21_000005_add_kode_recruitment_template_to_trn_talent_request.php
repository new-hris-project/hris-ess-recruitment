<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * trn_talent_request.kode_recruitment_template comes back (the user's call, 2026-11-21), nullable: HR may choose the recruitment
 * template of a PTK when filing it, until it is approved. The process of a PTK's candidates is then the PTK's template, else its
 * recruiter's, else the default (MstRecruitmentTemplateModel::forTalentRequest). Null = no choice (every PTK filed before this).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('trn_talent_request', 'kode_recruitment_template')) {
            Schema::table('trn_talent_request', function (Blueprint $table) {
                $table->string('kode_recruitment_template', 10)->nullable()->after('id_struktur_organisasi_detail')
                    ->comment('Template HR chose for the PTK (FK to mst_recruitment_template.kode); null = recruiter template, else default');
                $table->foreign('kode_recruitment_template', 'FK_trn_talent_request_to_recruitment_template')
                    ->references('kode')->on('mst_recruitment_template')
                    ->onUpdate('cascade');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('trn_talent_request', 'kode_recruitment_template')) {
            Schema::table('trn_talent_request', function (Blueprint $table) {
                $table->dropForeign('FK_trn_talent_request_to_recruitment_template');
                $table->dropColumn('kode_recruitment_template');
            });
        }
    }
};
