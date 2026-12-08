<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Offering letter from the approved C&B proposal (spec docs/superpowers/specs/2026-11-20-offering-letter-generate-design.md):
 * - trn_cnb_proposal: the candidate's answer to the approved version, taken by payroll by phone (setuju, nego, tolak);
 * - trn_cnb_proposal_history: the answer as a step;
 * - trn_offering_proposal: the letter sent to the portal is kept as its content (no PDF file), with the signature used;
 * - mst_tanda_tangan: each user's last signature, offered again at the next letter.
 * Additive only (the dummy DB is shared with the deployed server).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_cnb_proposal', function (Blueprint $table) {
            $table->enum('jawaban_kandidat', ['setuju', 'nego', 'tolak'])->nullable()->after('catatan_keputusan')
                ->comment("The candidate's answer to the approved version, recorded by payroll after the call");
            $table->dateTime('jawaban_at')->nullable()->after('jawaban_kandidat');
            $table->string('jawaban_by', 10)->nullable()->after('jawaban_at');
            $table->text('catatan_jawaban')->nullable()->after('jawaban_by');
        });

        DB::statement("ALTER TABLE trn_cnb_proposal_history MODIFY aksi ENUM('kirim', 'setujui', 'minta_revisi', 'setuju', 'nego', 'tolak') NOT NULL");

        Schema::table('trn_offering_proposal', function (Blueprint $table) {
            $table->json('isi_surat')->nullable()->after('signed_status')
                ->comment('The offering letter as sent to the portal (every printed value); the PDF is rendered from it');
            $table->unsignedSmallInteger('masa_percobaan_bulan')->nullable()->after('isi_surat');
            $table->string('ttd_url', 255)->nullable()->after('masa_percobaan_bulan')->comment('Signature image used on the letter (offering disk)');
            $table->string('letter_sent_by', 10)->nullable()->after('ttd_url')->comment('NIK who sent the letter to the portal');
        });

        Schema::create('mst_tanda_tangan', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->comment("Each user's last signature image, offered again at the next offering letter");
            $table->string('nik', 10)->primary();
            $table->string('file_url', 255)->comment('Path on the offering disk');
            $table->string('nama_file', 255)->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mst_tanda_tangan');
        Schema::table('trn_offering_proposal', function (Blueprint $table) {
            $table->dropColumn(['isi_surat', 'masa_percobaan_bulan', 'ttd_url', 'letter_sent_by']);
        });
        DB::statement("ALTER TABLE trn_cnb_proposal_history MODIFY aksi ENUM('kirim', 'setujui', 'minta_revisi') NOT NULL");
        Schema::table('trn_cnb_proposal', function (Blueprint $table) {
            $table->dropColumn(['jawaban_kandidat', 'jawaban_at', 'jawaban_by', 'catatan_jawaban']);
        });
    }
};
