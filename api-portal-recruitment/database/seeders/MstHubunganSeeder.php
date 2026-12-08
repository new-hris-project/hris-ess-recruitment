<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Starting list of relationship types. Safe to re-run: rows are keyed by kode. */
class MstHubunganSeeder extends Seeder
{
    public function run(): void
    {
        $hubungan = [
            'HB01' => 'Ayah',
            'HB02' => 'Ibu',
            'HB03' => 'Suami',
            'HB04' => 'Istri',
            'HB05' => 'Anak',
            'HB06' => 'Saudara kandung',
            'HB07' => 'Kerabat',
            'HB08' => 'Teman',
            'HB09' => 'Atasan',
            'HB10' => 'Rekan kerja',
            'HB99' => 'Lainnya',
        ];

        $now = now();
        foreach ($hubungan as $kode => $nama) {
            DB::table('mst_hubungan')->updateOrInsert(
                ['kode' => $kode],
                ['nama' => $nama, 'aktif' => true, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }
}
