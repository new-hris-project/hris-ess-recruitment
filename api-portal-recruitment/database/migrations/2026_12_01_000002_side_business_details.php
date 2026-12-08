<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Application form F.2 (2026-12-01): "Do you have a business or other business activity outside work, including owning or running
 * land, plantations or another business?" When yes: kind, location, size / scale (free text with its unit) and the candidate's role
 * (pemilik / pengelola / mitra / lainnya + text). keterangan_usaha_sampingan (the old one-line answer) stays but is no longer asked.
 * Existing rows are set to "no" for this question (the user's call): nobody has to answer it again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate_detail', function (Blueprint $table) {
            $table->string('jenis_usaha', 150)->nullable()->after('keterangan_usaha_sampingan')->comment('Kind of business / ownership');
            $table->string('lokasi_usaha', 255)->nullable()->after('jenis_usaha')->comment('Location of the business / land');
            $table->string('skala_usaha', 100)->nullable()->after('lokasi_usaha')->comment('Land size / scale with its unit (Ha, m2, unit)');
            $table->enum('peran_usaha', ['pemilik', 'pengelola', 'mitra', 'lainnya'])->nullable()->after('skala_usaha');
            $table->string('peran_usaha_lainnya', 100)->nullable()->after('peran_usaha')->comment('Role typed when peran_usaha = lainnya');
        });

        DB::table('trn_candidate_detail')->update(['punya_usaha_sampingan' => false]);
    }

    public function down(): void
    {
        Schema::table('trn_candidate_detail', function (Blueprint $table) {
            $table->dropColumn(['jenis_usaha', 'lokasi_usaha', 'skala_usaha', 'peran_usaha', 'peran_usaha_lainnya']);
        });
    }
};
