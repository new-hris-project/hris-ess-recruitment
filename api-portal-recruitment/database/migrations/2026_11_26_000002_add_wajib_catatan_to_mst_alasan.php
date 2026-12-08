<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Lainnya" reasons (UAT 37, 2026-11-26): every reason dropdown of the recruitment process gets an "Other" choice whose notes are
 * required, so the recruiter writes the reason when none of the master fits.
 * - mst_alasan.wajib_catatan: the notes are required with this reason (ApiRequest::reasonNoteRule()); HR can set it on any reason.
 * - "Lainnya" for each kategori: AL99 (umum) and AO99 (offering), wajib_catatan = 1. Kept when already there.
 * - trn_talent_pool.catatan: the notes of the pool reason (release, save to pool, manual input), which had nowhere to go.
 */
return new class extends Migration
{
    private const OTHERS = [
        ['kode' => 'AL99', 'nama' => 'Lainnya', 'kategori' => 'umum'],
        ['kode' => 'AO99', 'nama' => 'Lainnya', 'kategori' => 'offering'],
    ];

    public function up(): void
    {
        if (!Schema::hasColumn('mst_alasan', 'wajib_catatan')) {
            Schema::table('mst_alasan', function (Blueprint $table) {
                $table->boolean('wajib_catatan')->default(false)->after('kategori');
            });
        }
        if (!Schema::hasColumn('trn_talent_pool', 'catatan')) {
            Schema::table('trn_talent_pool', function (Blueprint $table) {
                $table->string('catatan', 1000)->nullable()->after('kode_alasan');
            });
        }

        $now = now(resolve('app_timezone'));
        foreach (self::OTHERS as $row) {
            if (DB::table('mst_alasan')->where('kode', $row['kode'])->exists()) continue;
            DB::table('mst_alasan')->insert([...$row, 'wajib_catatan' => true, 'aktif' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('mst_alasan')->whereIn('kode', array_column(self::OTHERS, 'kode'))->delete();
        Schema::table('trn_talent_pool', fn(Blueprint $table) => $table->dropColumn('catatan'));
        Schema::table('mst_alasan', fn(Blueprint $table) => $table->dropColumn('wajib_catatan'));
    }
};
