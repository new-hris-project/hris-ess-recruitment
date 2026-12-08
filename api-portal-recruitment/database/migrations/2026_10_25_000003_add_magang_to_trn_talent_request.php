<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PTK magang (intern) from MSS: outside the org structure, so no vacant slot. id_struktur_organisasi_detail holds the
 * requester's node (the unit the intern is placed in), is_magang marks it, posisi_magang is the intern position / field
 * typed by the requester. One PTK = one intern. The kind of hire is an hr_master.mst_tipe_karyawan row with is_ptk_magang = 1.
 * Already applied by hand on the dummy server (2026-10-25); the hasColumn checks keep this safe to run there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_talent_request', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_talent_request', 'is_magang')) {
                $table->boolean('is_magang')->default(false)->after('jumlah_kebutuhan')
                    ->comment('PTK magang: di luar struktur, id_struktur_organisasi_detail = node pemohon (unit penempatan)');
            }
            if (!Schema::hasColumn('trn_talent_request', 'posisi_magang')) {
                $table->string('posisi_magang', 255)->nullable()->after('is_magang')
                    ->comment('Nama posisi / bidang magang (PTK magang tidak punya posisi struktur)');
            }
        });
    }

    public function down(): void
    {
        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->dropColumn(['is_magang', 'posisi_magang']);
        });
    }
};
