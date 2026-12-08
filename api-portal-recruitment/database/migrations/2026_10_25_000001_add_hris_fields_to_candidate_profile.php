<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The profile fields HRIS's new-employee form needs (spec 2026-10-25-profile-fields-for-hris-design.md): the KTP address, a family
 * member's gender and whether they are alive, and job experience start / end dates. Old rows keep their free-text periode; nothing
 * is parsed from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_candidate_detail', function (Blueprint $table) {
            $table->boolean('alamat_ktp_sama')->nullable()->after('alamat_saat_ini')
                ->comment('KTP address is the same as the current address; NULL = not answered');
            $table->text('alamat_ktp')->nullable()->after('alamat_ktp_sama')->comment('KTP address when it is not the same');
        });

        Schema::table('trn_candidate_family', function (Blueprint $table) {
            $table->enum('jenis_kelamin', ['L', 'P'])->nullable()->after('kode_hubungan')
                ->comment('Set by the API for ayah/suami (L) and ibu/istri (P)');
            $table->boolean('masih_hidup')->default(true)->after('tanggal_lahir');
        });

        Schema::table('trn_candidate_job_experience', function (Blueprint $table) {
            $table->date('tanggal_mulai')->nullable()->after('periode')->comment('First day of the start month');
            $table->date('tanggal_selesai')->nullable()->after('tanggal_mulai')->comment('First day of the end month; NULL = still working there');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate_detail', function (Blueprint $table) {
            $table->dropColumn(['alamat_ktp_sama', 'alamat_ktp']);
        });
        Schema::table('trn_candidate_family', function (Blueprint $table) {
            $table->dropColumn(['jenis_kelamin', 'masih_hidup']);
        });
        Schema::table('trn_candidate_job_experience', function (Blueprint $table) {
            $table->dropColumn(['tanggal_mulai', 'tanggal_selesai']);
        });
    }
};
