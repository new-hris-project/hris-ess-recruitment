<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Others" on the application form (UAT 35, 2026-11-26): a candidate whose birth city, institution or major is not in the HRIS
 * master types it instead. The text is kept next to the code (one of the two is filled); HR picks the master code for it in
 * web-hris before the onboarding transfer, which needs the codes.
 */
return new class extends Migration
{
    private const TABLE = 'trn_candidate_detail';

    public function up(): void
    {
        if (Schema::hasColumn(self::TABLE, 'tempat_lahir_lainnya')) return;

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string('tempat_lahir_lainnya', 100)->nullable()->after('tempat_lahir');
            $table->string('institusi_pendidikan_lainnya', 150)->nullable()->after('kode_institusi_pendidikan');
            $table->string('jurusan_pendidikan_lainnya', 150)->nullable()->after('kode_jurusan_pendidikan');
        });
    }

    public function down(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropColumn(['tempat_lahir_lainnya', 'institusi_pendidikan_lainnya', 'jurusan_pendidikan_lainnya']);
        });
    }
};
