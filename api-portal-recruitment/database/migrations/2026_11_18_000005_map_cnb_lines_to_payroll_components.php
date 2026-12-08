<?php

use App\Support\CnbFormDefinition;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The payroll salary component of each C&B form line, agreed with HR on 2026-11-18, set on every C&B form template line that has
 * none yet, then copied to the candidates' saved lines. "Other" and benefit lines stay without a code.
 */
return new class extends Migration
{
    private const MAP = [
        'gaji_pokok' => 'I01', 'tunjangan_kinerja_jabatan' => 'I19', 'tunjangan_makan' => 'I25', 'tunjangan_transportasi' => 'I27',
        'tunjangan_komunikasi' => 'I71', 'tunjangan_pajak' => 'I52', 'lembur' => 'I51', 'thr' => 'I57', 'bonus' => 'I24',
        'bantuan_perjalanan_cuti' => 'I15', 'tunjangan_cuti' => 'I97',
    ];

    public function up(): void
    {
        $forms = DB::table('mst_recruitment_form')->where('jenis_form', 'cnb_form')->pluck('kode');
        foreach (self::MAP as $key => $code) {
            DB::table('mst_recruitment_form_field as f')
                ->join('mst_recruitment_form_section as s', 's.kode', '=', 'f.kode_section')
                ->whereIn('s.kode_form', $forms)->where('f.binding', "cnb_item.$key")->whereNull('f.kode_komponen_gaji')
                ->update(['f.kode_komponen_gaji' => $code]);
        }
        foreach ($forms as $form) CnbFormDefinition::syncItems($form);
    }

    /** The codes are data HR may have changed since: down leaves them. */
    public function down(): void
    {
    }
};
