<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Onboarding without an offering: when `offering` is not on the candidate's step list there is no offer to read the terms
 * from, so HR types them on the onboarding. id_offering becomes nullable (null = no offering) and the terms the letter,
 * Posting and the HRIS transfer need get their own columns. They are only used when id_offering is null; otherwise the
 * offer's latest proposal stays the source.
 */
return new class extends Migration
{
    /** column => [master table, master key] for the terms that point at a master; durasi_kontrak_bulan has none. */
    private const TERMS = [
        'kode_tipe_karyawan' => ['mst_tipe_karyawan', 'kode'],
        'kode_posisi' => ['mst_posisi', 'kode'],
        'kode_tingkat_jabatan' => ['mst_tingkat_jabatan', 'kode'],
        'kode_perusahaan' => ['mst_perusahaan', 'kode'],
        'kode_lokasi' => ['mst_lokasi', 'kode'],
        'nik_atasan' => ['mst_biodata', 'nik'],
    ];

    public function up(): void
    {
        DB::statement("ALTER TABLE trn_onboarding MODIFY id_offering BIGINT UNSIGNED NULL COMMENT 'The offering this onboarding follows, FK to trn_offering.id; null when the candidate has no offering step (terms are typed here)'");

        Schema::table('trn_onboarding', function (Blueprint $table) {
            $table->string('kode_tipe_karyawan', 5)->nullable()->after('tanggal_bergabung')->comment('Employment status, only without an offering; FK to hr_master.mst_tipe_karyawan.kode');
            $table->unsignedSmallInteger('durasi_kontrak_bulan')->nullable()->after('kode_tipe_karyawan')->comment('Contract months for a PKWT, only without an offering');
            $table->string('kode_posisi', 15)->nullable()->after('durasi_kontrak_bulan')->comment('Only without an offering; FK to hr_master.mst_posisi.kode');
            $table->string('kode_tingkat_jabatan', 5)->nullable()->after('kode_posisi')->comment('Grade, only without an offering; FK to hr_master.mst_tingkat_jabatan.kode');
            $table->string('kode_perusahaan', 5)->nullable()->after('kode_tingkat_jabatan')->comment('Only without an offering; FK to hr_master.mst_perusahaan.kode');
            $table->string('kode_lokasi', 15)->nullable()->after('kode_perusahaan')->comment('Only without an offering; FK to hr_master.mst_lokasi.kode');
            $table->string('nik_atasan', 10)->nullable()->after('kode_lokasi')->comment('Report to, only without an offering; FK to hr_master.mst_biodata.nik');

            $hrMaster = config('database.connections.hr_master_2026.database');
            foreach (self::TERMS as $column => [$master, $key]) {
                $table->foreign($column, "FK_trn_onboarding_{$column}")->references($key)->on("{$hrMaster}.{$master}")->onUpdate('cascade');
            }
        });
    }

    public function down(): void
    {
        Schema::table('trn_onboarding', function (Blueprint $table) {
            foreach (array_keys(self::TERMS) as $column) {
                $table->dropForeign("FK_trn_onboarding_{$column}");
            }
            $table->dropColumn([...array_keys(self::TERMS), 'durasi_kontrak_bulan']);
        });

        // only safe while no row has a null id_offering
        DB::statement("ALTER TABLE trn_onboarding MODIFY id_offering BIGINT UNSIGNED NOT NULL COMMENT 'The passed offering this onboarding follows, FK to trn_offering.id'");
    }
};
