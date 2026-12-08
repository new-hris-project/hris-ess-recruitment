<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Candidate Profile Form (Portal 1, filled with the application) no longer asks for the position based on experience: the
 * application form (Portal 2) has the job experiences. Years of experience stays and becomes required; the last education level stays.
 * Data only, on the form templates already stored (App\Support\DefaultRecruitmentForms only fills a new database):
 * - the position field is hidden (aktif 0) and unbound, so the form builder can still save the template and the answers stay;
 * - years of experience becomes a required system field (wajib, sistem), as the catalog now says.
 * The trn_applied_candidate columns stay as they are.
 */
return new class extends Migration
{
    private const FIELDS = 'mst_recruitment_form_field';

    /** The profile form fields: field -> section -> form of kind profile_form. */
    private function profileFields(string $binding)
    {
        return DB::table(self::FIELDS . ' as f')
            ->join('mst_recruitment_form_section as s', 's.kode', '=', 'f.kode_section')
            ->join('mst_recruitment_form as m', 'm.kode', '=', 's.kode_form')
            ->where('m.jenis_form', 'profile_form')
            ->where('f.binding', $binding);
    }

    public function up(): void
    {
        $this->profileFields('applied.posisi_pengalaman')->update([
            'f.aktif' => false, 'f.wajib' => false, 'f.sistem' => false, 'f.binding' => null, 'f.tampil_jika' => null,
        ]);

        $this->profileFields('applied.tahun_pengalaman')->update(['f.wajib' => true, 'f.sistem' => true, 'f.aktif' => true]);
    }

    public function down(): void
    {
        // best effort: the position field comes back bound by its key, as the default template had it
        DB::table(self::FIELDS . ' as f')
            ->join('mst_recruitment_form_section as s', 's.kode', '=', 'f.kode_section')
            ->join('mst_recruitment_form as m', 'm.kode', '=', 's.kode_form')
            ->where('m.jenis_form', 'profile_form')
            ->where('f.kode_field', 'posisi_pengalaman')
            ->whereNull('f.binding')
            ->update(['f.binding' => 'applied.posisi_pengalaman', 'f.aktif' => true, 'f.wajib' => true, 'f.sistem' => false]);

        $this->profileFields('applied.tahun_pengalaman')->update(['f.wajib' => false, 'f.sistem' => false]);
    }
};
