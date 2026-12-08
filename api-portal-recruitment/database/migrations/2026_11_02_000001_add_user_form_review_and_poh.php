<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The user interview form is reviewed (the user's call, 2026-11-02): HR picks, besides the user who fills the user form, another
 * invited user who approves or rejects it (penyetuju) through their own link (review_token*). The review is on the form filler's
 * row (review_status: null = waiting, approved, rejected + the required reason); every decision is kept in
 * trn_interview_form_review. A rejected form is reopened by HR (a new form link) and reviewed again. The HR form is not reviewed.
 * Also the candidate's point of hire (kode_poh, a mst_lokasi kode) set by the recruiter; both are needed to pass the interview.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('trn_interview_interviewer', 'penyetuju')) {
            Schema::table('trn_interview_interviewer', function (Blueprint $table) {
                $table->boolean('penyetuju')->default(false)->after('pengisi_form');
                $table->string('review_token_hash', 64)->nullable()->after('form_submit_ua')->index();
                $table->text('review_token')->nullable()->after('review_token_hash');
                $table->string('review_status', 20)->nullable()->after('review_token');
                $table->text('review_alasan')->nullable()->after('review_status');
                $table->dateTime('reviewed_at')->nullable()->after('review_alasan');
                $table->string('reviewed_by', 10)->nullable()->after('reviewed_at');
            });
        }

        if (!Schema::hasTable('trn_interview_form_review')) {
            Schema::create('trn_interview_form_review', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kode_interview')->index();
                $table->string('nik_pengisi', 10);
                $table->string('nik_penyetuju', 10);
                $table->string('keputusan', 20);
                $table->text('alasan')->nullable();
                $table->string('review_ip', 45)->nullable();
                $table->string('review_ua', 255)->nullable();
                $table->dateTime('created_at')->nullable();
            });
        }

        if (!Schema::hasColumn('trn_candidate', 'kode_poh')) {
            Schema::table('trn_candidate', function (Blueprint $table) {
                $table->string('kode_poh', 15)->nullable()->after('kode_recruitment_template');
            });
        }
    }

    public function down(): void
    {
        Schema::table('trn_candidate', fn(Blueprint $table) => $table->dropColumn('kode_poh'));
        Schema::dropIfExists('trn_interview_form_review');
        Schema::table('trn_interview_interviewer', function (Blueprint $table) {
            $table->dropIndex(['review_token_hash']);
            $table->dropColumn(['penyetuju', 'review_token_hash', 'review_token', 'review_status', 'review_alasan', 'reviewed_at', 'reviewed_by']);
        });
    }
};
