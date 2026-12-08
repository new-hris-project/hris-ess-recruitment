<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The NPWP document now asks WNI or WNA first (trn_document_administration_item.data.warga_negara, App\Support\DocumentData):
 * a WNI uploads the KTP (the NIK is the NPWP), a WNA uploads the NPWP card. Data only: the description the portal shows under it.
 */
return new class extends Migration
{
    private const OLD = 'Kartu NPWP, terbaca jelas.';
    private const NEW = 'WNI: unggah KTP (NIK berlaku sebagai NPWP). WNA: unggah kartu NPWP. Terbaca jelas.';

    public function up(): void
    {
        DB::table('mst_dokumen')->where('kode', 'NPWP')->where('deskripsi', self::OLD)->update(['deskripsi' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('mst_dokumen')->where('kode', 'NPWP')->where('deskripsi', self::NEW)->update(['deskripsi' => self::OLD]);
    }
};
