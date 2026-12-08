<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The benefit rows of a C&B proposal follow the candidate's C&B form template (spec 2026-11-18-cnb-proposal-sheet-redesign-design.md):
 * a row is a template benefit line (kode_field, urutan) or a free row payroll adds (nama only), filled the way the line is
 * (cnb_isian), with the current / expected / proposal answers as {jumlah, ya_tidak, hari, tenor_tahun, keterangan}.
 * Expand step only: id_benefit becomes nullable and teks_* / keterangan stay, so the API already deployed on the same database keeps
 * working. The 4 existing rows become free rows named after their mst_cnb_benefit name, their texts moved into the answers.
 * A later contract step (after HRIS stops using id_benefit) drops id_benefit, the texts and mst_cnb_benefit.
 */
return new class extends Migration
{
    private const ISIAN = ['amount', 'ya_tidak', 'hari', 'teks', 'ya_tidak_teks', 'ya_tidak_amount_tenor'];

    public function up(): void
    {
        Schema::table('trn_cnb_proposal_benefit', function (Blueprint $table) {
            $table->string('kode_field', 50)->nullable()->after('id_benefit')->comment('C&B form template benefit line; null = a free row payroll added');
            $table->unsignedTinyInteger('urutan')->default(1)->after('kode_field')->comment('Line number of a repeatable line');
            $table->string('nama', 150)->nullable()->after('urutan')->comment('Template label, the candidate\'s name for a repeatable line, or the free row\'s name');
            $table->enum('cnb_isian', self::ISIAN)->nullable()->after('nama')->comment('How the row is filled (as the C&B form line)');
            $table->json('nilai_current')->nullable()->after('cnb_isian')->comment('{jumlah, ya_tidak, hari, tenor_tahun, keterangan}');
            $table->json('nilai_expected')->nullable()->after('nilai_current');
            $table->json('nilai_proposal')->nullable()->after('nilai_expected');
        });
        DB::statement('ALTER TABLE trn_cnb_proposal_benefit MODIFY id_benefit BIGINT UNSIGNED NULL');

        foreach (DB::table('trn_cnb_proposal_benefit as b')->leftJoin('mst_cnb_benefit as m', 'm.id', '=', 'b.id_benefit')
            ->whereNull('b.nama')->get(['b.id', 'm.nama', 'b.teks_current', 'b.teks_proposal']) as $row) {
            $answer = fn(?string $text): ?string => $text === null ? null : json_encode(['keterangan' => $text]);
            DB::table('trn_cnb_proposal_benefit')->where('id', $row->id)->update([
                'nama' => $row->nama ?? 'Benefit', 'cnb_isian' => 'teks',
                'nilai_current' => $answer($row->teks_current), 'nilai_proposal' => $answer($row->teks_proposal),
            ]);
        }
    }

    /** Rows without a benefit of the master (made after this step) are deleted. */
    public function down(): void
    {
        DB::table('trn_cnb_proposal_benefit')->whereNull('id_benefit')->delete();
        DB::statement('ALTER TABLE trn_cnb_proposal_benefit MODIFY id_benefit BIGINT UNSIGNED NOT NULL');
        Schema::table('trn_cnb_proposal_benefit', function (Blueprint $table) {
            $table->dropColumn(['kode_field', 'urutan', 'nama', 'cnb_isian', 'nilai_current', 'nilai_expected', 'nilai_proposal']);
        });
    }
};
