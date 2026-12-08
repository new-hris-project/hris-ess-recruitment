<?php

use App\Support\TalentRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * trn_talent_request.kode_perusahaan: the company the hire joins, kept on the PTK. A replacement takes the company of the person
 * replaced (their company history on their last working day, App\Support\TalentRequest::companyOf); a new seat or a hire outside
 * the structure stays empty and the company is chosen at the offering. Posting copies it to the vacancy. Existing replacement PTKs
 * are filled the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::table('trn_talent_request', function (Blueprint $table) use ($hrMaster) {
            $table->string('kode_perusahaan', 15)->nullable()->after('id_struktur_organisasi_detail')
                ->comment('Company of the hire: the replaced person\'s for a replacement, else empty (chosen at the offering); FK to hr_master.mst_perusahaan.kode');
            $table->foreign('kode_perusahaan', 'FK_trn_talent_request_kode_perusahaan_to_perusahaan')
                ->references('kode')->on("{$hrMaster}.mst_perusahaan")
                ->onUpdate('cascade');
        });

        $rows = DB::table('trn_talent_request')->where('alasan_kebutuhan', 'penggantian')->whereNotNull('nik_digantikan')
            ->get(['kode', 'nik_digantikan', 'tanggal_terakhir_bekerja']);
        foreach ($rows as $row) {
            $company = TalentRequest::companyOf($row->nik_digantikan, $row->tanggal_terakhir_bekerja);
            if ($company) DB::table('trn_talent_request')->where('kode', $row->kode)->update(['kode_perusahaan' => $company]);
        }
    }

    public function down(): void
    {
        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->dropForeign('FK_trn_talent_request_kode_perusahaan_to_perusahaan');
            $table->dropColumn('kode_perusahaan');
        });
    }
};
