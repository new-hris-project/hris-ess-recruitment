<?php

use App\Models\MstRecruitmentFormFieldModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recruitment redesign (2026-11-29):
 * - reviewed_at / reviewed_by: a recruiter marks an applicant's CV as read so nobody reads it again (shared by every recruiter);
 *   Shortlist, Pick and To pool set it too.
 * - perusahaan_terakhir: the applicant's last company, asked on the career site next to the position based on experience.
 *   The stored profile forms get the field right after posisi_pengalaman, with the same "not a fresh graduate" rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_applied_candidate', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_applied_candidate', 'perusahaan_terakhir')) {
                $table->string('perusahaan_terakhir', 150)->nullable()->after('posisi_pengalaman');
            }
            if (!Schema::hasColumn('trn_applied_candidate', 'reviewed_at')) {
                $table->dateTime('reviewed_at')->nullable()->after('status');
                $table->string('reviewed_by', 20)->nullable()->after('reviewed_at');
            }
        });

        // applicants HR already decided on (shortlisted, picked or saved to the pool) count as read
        DB::table('trn_applied_candidate as a')
            ->whereNull('a.reviewed_at')
            ->where(fn($q) => $q->where('a.status', 'shortlisted')->orWhereNotNull('a.kode_talent_pool')
                ->orWhereExists(fn($q) => $q->selectRaw('1')->from('trn_candidate as c')->whereColumn('c.kode_applied_candidate', 'a.kode')))
            ->update(['a.reviewed_at' => DB::raw('a.updated_at')]);

        $positions = DB::table('mst_recruitment_form_field as f')
            ->join('mst_recruitment_form_section as s', 's.kode', '=', 'f.kode_section')
            ->join('mst_recruitment_form as m', 'm.kode', '=', 's.kode_form')
            ->where('m.jenis_form', 'profile_form')
            ->where('f.binding', 'applied.posisi_pengalaman')
            ->get(['f.kode_section', 'f.urutan']);
        foreach ($positions as $position) {
            $exists = DB::table('mst_recruitment_form_field')->where('kode_section', $position->kode_section)
                ->where('kode_field', 'perusahaan_terakhir')->exists();
            if ($exists) continue;
            DB::table('mst_recruitment_form_field')->where('kode_section', $position->kode_section)
                ->where('urutan', '>', $position->urutan)->increment('urutan');
            MstRecruitmentFormFieldModel::createWithKode([
                'kode_section' => $position->kode_section,
                'kode_field' => 'perusahaan_terakhir',
                'label' => 'Last company',
                'tipe' => 'text',
                'wajib' => true,
                'sistem' => false,
                'binding' => 'applied.perusahaan_terakhir',
                'lebar' => 'half',
                'tampil_jika' => ['field' => 'is_fresh_graduate', 'operator' => '!=', 'nilai' => '1'],
                'urutan' => $position->urutan + 1,
                'aktif' => true,
            ]);
        }
    }

    public function down(): void
    {
        $fields = DB::table('mst_recruitment_form_field')->where('binding', 'applied.perusahaan_terakhir')->get(['kode', 'kode_section', 'urutan']);
        foreach ($fields as $field) {
            DB::table('mst_recruitment_form_field')->where('kode', $field->kode)->delete();
            DB::table('mst_recruitment_form_field')->where('kode_section', $field->kode_section)
                ->where('urutan', '>', $field->urutan)->decrement('urutan');
        }
        Schema::table('trn_applied_candidate', fn(Blueprint $table) => $table->dropColumn(['perusahaan_terakhir', 'reviewed_at', 'reviewed_by']));
    }
};
