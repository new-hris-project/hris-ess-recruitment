<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Starting list of reasons for releasing or blacklisting a candidate. Safe to re-run: rows are keyed by kode. */
class MstAlasanSeeder extends Seeder
{
    public function run(): void
    {
        $alasan = [
            'AL01' => 'Tidak berminat',
            'AL02' => 'Gaji tidak sesuai',
            'AL03' => 'Lokasi tidak sesuai',
            'AL04' => 'Sudah bekerja di tempat lain',
            'AL05' => 'Tidak dapat dihubungi',
            'AL06' => 'Data tidak valid',
            'AL07' => 'Tidak hadir tanpa kabar',
            'AL08' => 'Perilaku tidak profesional',
        ];

        $now = now();
        foreach ($alasan as $kode => $nama) {
            DB::table('mst_alasan')->updateOrInsert(
                ['kode' => $kode],
                ['nama' => $nama, 'aktif' => true, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }
}
