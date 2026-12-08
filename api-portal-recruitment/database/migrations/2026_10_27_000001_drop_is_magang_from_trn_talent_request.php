<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * trn_talent_request.is_magang is dropped: whether a PTK takes a seat of the org structure comes from its kind of hire
 * (hr_master.mst_tipe_karyawan.check_so, read through kode_tipe_karyawan). posisi_magang stays: the name of the position
 * picked below the requester for a kind of hire outside the structure (check_so = 0).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('trn_talent_request', 'is_magang')) {
            Schema::table('trn_talent_request', function (Blueprint $table) {
                $table->dropColumn('is_magang');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('trn_talent_request', 'is_magang')) {
            Schema::table('trn_talent_request', function (Blueprint $table) {
                $table->boolean('is_magang')->default(false)->after('jumlah_kebutuhan');
            });
        }
    }
};
