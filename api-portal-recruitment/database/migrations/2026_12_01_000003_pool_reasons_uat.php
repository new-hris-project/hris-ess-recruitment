<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * UAT 2026-12-01 (Database Kandidat & Candidate Pool no. 2): the reasons of Add to Candidate Pool (manual, from the Rejected tab
 * and Release to Candidate Pool in the recruitment process) become No Current Vacancy, Alternative Candidate, Position on Hold,
 * Potential for Other Position, Candidate Not Available, Future Opportunity, plus Other (typed note, AP99). The old reasons
 * (AP01–AP05) are switched off, not deleted: pool rows that use them keep their name.
 */
return new class extends Migration
{
    private const OLD = ['AP01', 'AP02', 'AP03', 'AP04', 'AP05'];

    private const NEW = [
        'AP06' => 'No Current Vacancy',
        'AP07' => 'Alternative Candidate',
        'AP08' => 'Position on Hold',
        'AP09' => 'Potential for Other Position',
        'AP10' => 'Candidate Not Available',
        'AP11' => 'Future Opportunity',
    ];

    public function up(): void
    {
        $now = now(config('app.timezone'));
        DB::table('mst_alasan')->whereIn('kode', self::OLD)->update(['aktif' => false, 'updated_at' => $now]);
        foreach (self::NEW as $kode => $nama) {
            DB::table('mst_alasan')->updateOrInsert(['kode' => $kode], [
                'nama' => $nama, 'kategori' => 'pool', 'wajib_catatan' => false, 'aktif' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        // Other: the recruiter types the reason (wajib_catatan)
        DB::table('mst_alasan')->where('kode', 'AP99')->update(['nama' => 'Other', 'wajib_catatan' => true, 'aktif' => true, 'updated_at' => $now]);
    }

    public function down(): void
    {
        $now = now(config('app.timezone'));
        DB::table('mst_alasan')->whereIn('kode', array_keys(self::NEW))->update(['aktif' => false, 'updated_at' => $now]);
        DB::table('mst_alasan')->whereIn('kode', self::OLD)->update(['aktif' => true, 'updated_at' => $now]);
        DB::table('mst_alasan')->where('kode', 'AP99')->update(['nama' => 'Lainnya', 'updated_at' => $now]);
    }
};
