<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C&B proposal approval by VP HR (spec docs/superpowers/specs/2026-11-20-cnb-approval-design.md): payroll sends the latest calculated
 * version, VP HR approves it or asks for a revision. trn_cnb_proposal gains the status and the last send / decision; every step is kept
 * in trn_cnb_proposal_history. Additive: existing versions are drafts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_cnb_proposal', function (Blueprint $table) {
            $table->enum('status', ['draft', 'submitted', 'approved', 'revision_requested'])->default('draft')->after('id_sumber')
                ->comment('draft, submitted (waiting for VP HR), approved, revision_requested');
            $table->dateTime('submitted_at')->nullable()->after('status');
            $table->string('submitted_by', 10)->nullable()->after('submitted_at');
            $table->text('catatan_kirim')->nullable()->after('submitted_by')->comment("Payroll's note to VP HR");
            $table->dateTime('decided_at')->nullable()->after('catatan_kirim');
            $table->string('decided_by', 10)->nullable()->after('decided_at');
            $table->text('catatan_keputusan')->nullable()->after('decided_by')->comment("VP HR's note (required for a revision)");
            $table->index(['status', 'submitted_at'], 'idx_trn_cnb_proposal_status');
        });

        Schema::create('trn_cnb_proposal_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_cnb_proposal');
            $table->enum('aksi', ['kirim', 'setujui', 'minta_revisi']);
            $table->text('catatan')->nullable();
            $table->string('nik', 10)->nullable();
            $table->dateTime('created_at')->nullable();

            $table->index('id_cnb_proposal', 'idx_trn_cnb_proposal_history_proposal');
            $table->foreign('id_cnb_proposal', 'FK_trn_cnb_proposal_history_to_proposal')->references('id')->on('trn_cnb_proposal')
                ->cascadeOnUpdate()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_cnb_proposal_history');
        Schema::table('trn_cnb_proposal', function (Blueprint $table) {
            $table->dropIndex('idx_trn_cnb_proposal_status');
            $table->dropColumn(['status', 'submitted_at', 'submitted_by', 'catatan_kirim', 'decided_at', 'decided_by', 'catatan_keputusan']);
        });
    }
};
