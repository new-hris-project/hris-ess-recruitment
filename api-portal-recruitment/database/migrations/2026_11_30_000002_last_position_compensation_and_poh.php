<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * UAT 2026-11-30, data only:
 * - The profile form's "Position based on experience" is "Last position" (picked from mst_posisi, else typed under Others).
 * - The Application Form drops "E. Compensation & Benefits" (the C&B form asks it); "F. Others" becomes "E. Others". The
 *   trn_candidate_detail columns stay. A field that already has answer rows is only switched off.
 * - trn_candidate.kode_poh holds a province (mst_provinsi) instead of a location: the stored locations become their province
 *   (mst_lokasi -> mst_kota -> kode_provinsi), the same hop HrisTransfer made; a location without a province is cleared.
 */
return new class extends Migration
{
    private const COMPENSATION = ['detail.gaji_saat_ini', 'detail.gaji_diharapkan'];

    private function fields(string $jenisForm)
    {
        return DB::table('mst_recruitment_form_field as f')
            ->join('mst_recruitment_form_section as s', 's.kode', '=', 'f.kode_section')
            ->join('mst_recruitment_form as m', 'm.kode', '=', 's.kode_form')
            ->where('m.jenis_form', $jenisForm);
    }

    public function up(): void
    {
        $this->fields('profile_form')->where('f.binding', 'applied.posisi_pengalaman')
            ->update(['f.label' => 'Last position', 'f.bantuan' => 'Pick a position, or type it under Others.']);

        $compensation = $this->fields('application_form')->whereIn('f.binding', self::COMPENSATION)->get(['f.kode', 'f.kode_section']);
        $answered = DB::table('trn_candidate_form_answer')->whereIn('kode_field', $compensation->pluck('kode'))->pluck('kode_field')->unique();
        DB::table('mst_recruitment_form_field')->whereIn('kode', $answered)
            ->update(['aktif' => false, 'wajib' => false, 'sistem' => false, 'binding' => null]);
        DB::table('mst_recruitment_form_field')->whereIn('kode', $compensation->pluck('kode')->diff($answered))->delete();
        foreach ($compensation->pluck('kode_section')->unique() as $section) {
            if (!DB::table('mst_recruitment_form_field')->where('kode_section', $section)->exists()) {
                DB::table('mst_recruitment_form_section')->where('kode', $section)->delete();
            }
        }
        DB::table('mst_recruitment_form_section as s')
            ->join('mst_recruitment_form as m', 'm.kode', '=', 's.kode_form')
            ->where('m.jenis_form', 'application_form')->where('s.judul', 'F. Others')
            ->update(['s.judul' => 'E. Others']);

        $hrMaster = $this->hrMaster();
        $rows = DB::table('trn_candidate')->whereNotNull('kode_poh')->pluck('kode_poh', 'kode');
        foreach ($rows as $kode => $poh) {
            if (DB::table($hrMaster . 'mst_provinsi')->where('kode', $poh)->exists()) continue;
            $province = DB::table($hrMaster . 'mst_lokasi as l')
                ->join($hrMaster . 'mst_kota as k', 'k.kode', '=', 'l.kode_kota')
                ->where('l.kode', $poh)->value('k.kode_provinsi');
            DB::table('trn_candidate')->where('kode', $kode)->update(['kode_poh' => $province]);
        }
    }

    /** hr_master's full name (prefix + database), as the app resolves it. */
    private function hrMaster(): string
    {
        return resolve('db_prefix') . resolve('db_hr_master');
    }

    public function down(): void
    {
        $this->fields('profile_form')->where('f.binding', 'applied.posisi_pengalaman')
            ->update(['f.label' => 'Position based on experience', 'f.bantuan' => null]);
        // the removed section and the converted POH codes are not brought back
    }
};
