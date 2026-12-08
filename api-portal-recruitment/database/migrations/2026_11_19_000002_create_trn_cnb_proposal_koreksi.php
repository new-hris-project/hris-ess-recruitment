<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll's corrections of what a candidate wrote in the C&B form (spec 2026-11-18-cnb-proposal-sheet-redesign-design.md). Only the
 * lines payroll corrects get a row; Generate applies them on top of the form, which itself is never changed. Per candidate, not per
 * version, so they survive a new Generate and new versions. One row per line and sisi ('semua' for pindah / abaikan):
 * - pindah: an other line goes into a template component (kode_komponen_gaji), added to it (jumlahkan) or replacing it (ganti);
 * - ubah: the amount and basis of one side (current / expected) of a line are corrected;
 * - abaikan: the line is left off the sheet.
 * kode_field is the C&B form line, or "#<payroll code>" for a template component the candidate did not fill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_cnb_proposal_koreksi', function (Blueprint $table) {
            $table->id();
            $table->string('kode_candidate', 14);
            $table->string('kode_field', 50)->comment('C&B form line (mst_recruitment_form_field binding key), or #<kode_komponen_gaji>');
            $table->unsignedTinyInteger('urutan')->default(1)->comment('Line number of a repeatable line');
            $table->enum('sisi', ['semua', 'current', 'expected'])->default('semua')->comment('semua for pindah / abaikan');
            $table->enum('aksi', ['pindah', 'ubah', 'abaikan']);
            $table->string('kode_komponen_gaji', 5)->nullable()->comment('pindah: the template component the line goes into');
            $table->enum('mode', ['jumlahkan', 'ganti'])->nullable()->comment('pindah: added to the component or replacing it');
            $table->decimal('jumlah', 15, 2)->nullable()->comment('ubah: the corrected amount (null = empty)');
            $table->enum('basis', ['gross', 'nett'])->nullable()->comment('ubah: the corrected basis');
            $table->text('alasan')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable();

            $table->unique(['kode_candidate', 'kode_field', 'urutan', 'sisi'], 'unique_trn_cnb_proposal_koreksi_line');
            $table->foreign('kode_candidate', 'FK_trn_cnb_proposal_koreksi_kode_candidate_to_candidate')->references('kode')->on('trn_candidate')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_cnb_proposal_koreksi');
    }
};
