<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * UAT 50 (2026-11-27): the Candidate Profile Form asks for the position based on experience again. The career site kept
 * asking for it, but POST /apply ignored it since 2026_11_21_000004, so HRIS showed "-". Data only: the field hidden by that
 * migration in the stored profile forms is shown and bound again, required unless the applicant is a fresh graduate.
 */
return new class extends Migration
{
    private function positionFields()
    {
        return DB::table('mst_recruitment_form_field as f')
            ->join('mst_recruitment_form_section as s', 's.kode', '=', 'f.kode_section')
            ->join('mst_recruitment_form as m', 'm.kode', '=', 's.kode_form')
            ->where('m.jenis_form', 'profile_form')
            ->where('f.kode_field', 'posisi_pengalaman');
    }

    public function up(): void
    {
        $this->positionFields()->whereNull('f.binding')->update([
            'f.binding' => 'applied.posisi_pengalaman', 'f.aktif' => true, 'f.wajib' => true, 'f.sistem' => false,
            'f.tampil_jika' => json_encode(['field' => 'is_fresh_graduate', 'operator' => '!=', 'nilai' => '1']),
        ]);
    }

    public function down(): void
    {
        $this->positionFields()->where('f.binding', 'applied.posisi_pengalaman')->update([
            'f.aktif' => false, 'f.wajib' => false, 'f.sistem' => false, 'f.binding' => null, 'f.tampil_jika' => null,
        ]);
    }
};
