<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The current and KTP addresses in parts (2026-12-01): the existing alamat_saat_ini / alamat_ktp stay the street line ("Alamat"),
 * next to them kecamatan, kota / kabupaten, provinsi, kode pos and negara. Indonesia (INA) takes the kecamatan, kota and provinsi
 * from hr_master (mst_kecamatan, seeded by api-hris docs/sql/2026-12-01-mst-kecamatan.sql); another country types them
 * (*_lainnya). Old rows keep their full address in alamat_*, the parts stay NULL.
 */
return new class extends Migration
{
    private const PARTS = ['saat_ini' => 'alamat_saat_ini', 'ktp' => 'alamat_ktp'];

    public function up(): void
    {
        Schema::table('trn_candidate_detail', function (Blueprint $table) {
            foreach (self::PARTS as $suffix => $after) {
                $table->string("kode_kecamatan_$suffix", 20)->nullable()->after($after)->comment('hr_master.mst_kecamatan (Indonesia)');
                $table->string("kecamatan_{$suffix}_lainnya", 100)->nullable()->after("kode_kecamatan_$suffix")->comment('Kecamatan typed for another country');
                $table->string("kode_kota_$suffix", 15)->nullable()->after("kecamatan_{$suffix}_lainnya")->comment('hr_master.mst_kota (Indonesia)');
                $table->string("kota_{$suffix}_lainnya", 100)->nullable()->after("kode_kota_$suffix")->comment('City typed for another country');
                $table->string("kode_provinsi_$suffix", 20)->nullable()->after("kota_{$suffix}_lainnya")->comment('hr_master.mst_provinsi (Indonesia)');
                $table->string("provinsi_{$suffix}_lainnya", 100)->nullable()->after("kode_provinsi_$suffix")->comment('Province typed for another country');
                $table->string("kode_pos_$suffix", 10)->nullable()->after("provinsi_{$suffix}_lainnya");
                $table->string("kode_negara_$suffix", 3)->nullable()->after("kode_pos_$suffix")->comment('hr_master.mst_negara');
            }
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate_detail', function (Blueprint $table) {
            foreach (array_keys(self::PARTS) as $suffix) {
                $table->dropColumn(["kode_kecamatan_$suffix", "kecamatan_{$suffix}_lainnya", "kode_kota_$suffix", "kota_{$suffix}_lainnya", "kode_provinsi_$suffix",
                    "provinsi_{$suffix}_lainnya", "kode_pos_$suffix", "kode_negara_$suffix"]);
            }
        });
    }
};
