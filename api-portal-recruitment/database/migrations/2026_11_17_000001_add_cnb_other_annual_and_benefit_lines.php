<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C&B form: candidates add their own annual allowances and benefits, one line each (up to 7, like Tunjangan Lainnya).
 * - kode_komponen gains tunjangan_tahunan_lainnya (section C, amount + nett/gross, name in keterangan).
 * - nama holds the name of a Benefit Lainnya line; its keterangan stays the text of each side.
 */
return new class extends Migration
{
    private const BEFORE = ['gaji_pokok', 'tunjangan_kinerja_jabatan', 'tunjangan_makan', 'tunjangan_transportasi', 'tunjangan_komunikasi',
        'tunjangan_pajak', 'lembur', 'tunjangan_lainnya', 'thr', 'bonus', 'bantuan_perjalanan_cuti', 'tunjangan_cuti', 'bpjs_ketenagakerjaan',
        'bpjs_kesehatan', 'medical_rawat_jalan', 'rawat_inap_tarif_kamar', 'rawat_inap_batas_klaim', 'asuransi', 'hari_cuti',
        'kendaraan_operasional', 'car_ownership_program', 'benefit_lainnya'];

    private function setComponents(array $components): void
    {
        $list = implode(',', array_map(fn($c) => "'$c'", $components));
        DB::statement("ALTER TABLE trn_candidate_cnb_item MODIFY kode_komponen ENUM($list) NOT NULL");
    }

    public function up(): void
    {
        $after = self::BEFORE;
        array_splice($after, array_search('tunjangan_cuti', $after) + 1, 0, ['tunjangan_tahunan_lainnya']);
        $this->setComponents($after);

        Schema::table('trn_candidate_cnb_item', function (Blueprint $table) {
            $table->string('nama', 150)->nullable()->after('tenor_tahun')->comment('Name of a Benefit lainnya line');
        });
        DB::statement("ALTER TABLE trn_candidate_cnb_item MODIFY urutan TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Line number; 1 to 7 on tunjangan_lainnya, tunjangan_tahunan_lainnya and benefit_lainnya, else 1'");
        DB::statement("ALTER TABLE trn_candidate_cnb_item MODIFY keterangan TEXT NULL COMMENT 'Name of a Tunjangan (tahunan) lainnya line, vehicle type/plafon, or the Benefit lainnya text of a side'");
    }

    public function down(): void
    {
        DB::table('trn_candidate_cnb_item')->where('kode_komponen', 'tunjangan_tahunan_lainnya')->delete();
        DB::table('trn_candidate_cnb_item')->where('kode_komponen', 'benefit_lainnya')->where('urutan', '>', 1)->delete();
        $this->setComponents(self::BEFORE);
        Schema::table('trn_candidate_cnb_item', function (Blueprint $table) {
            $table->dropColumn('nama');
        });
    }
};
