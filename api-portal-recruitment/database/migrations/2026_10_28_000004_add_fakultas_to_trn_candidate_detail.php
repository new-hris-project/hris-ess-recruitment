<?php

use App\Models\MstRecruitmentFormFieldModel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faculty and "highest education" of the last education become candidate data (the user's call, 2026-10-28; brief
 * "Candidate Application Form" section C), like the major, instead of custom form answers:
 * - trn_candidate_detail.fakultas, .pendidikan_tertinggi (is the last education the highest one)
 * - the existing form templates get both fields bound to them in their education section, after the institution (the forms
 *   with a candidate keep their sections; only these two fields are added).
 */
return new class extends Migration
{
    private const FIELDS = [
        ['kode_field' => 'fakultas', 'label' => 'Faculty', 'tipe' => 'text', 'binding' => 'detail.fakultas', 'max_panjang' => 150],
        ['kode_field' => 'pendidikan_tertinggi', 'label' => 'Highest education', 'tipe' => 'yes_no', 'binding' => 'detail.pendidikan_tertinggi', 'max_panjang' => null],
    ];

    public function up(): void
    {
        // MySQL DDL is not rolled back: a run that failed after this step left the columns
        if (!Schema::hasColumn('trn_candidate_detail', 'fakultas')) {
            Schema::table('trn_candidate_detail', function (Blueprint $table) {
                $table->string('fakultas', 150)->nullable()->after('kode_jurusan_pendidikan');
                $table->boolean('pendidikan_tertinggi')->nullable()->after('fakultas');
            });
        }

        $fields = MstRecruitmentFormFieldModel::query();
        $sections = (clone $fields)->where('binding', 'detail.kode_institusi_pendidikan')->pluck('urutan', 'kode_section');
        foreach ($sections as $section => $after) {
            $taken = (clone $fields)->where('kode_section', $section)->whereIn('binding', array_column(self::FIELDS, 'binding'))->exists();
            if ($taken) continue;

            DB::transaction(function () use ($section, $after) {
                // room after the institution for the two new fields
                MstRecruitmentFormFieldModel::where('kode_section', $section)->where('urutan', '>', $after)->increment('urutan', count(self::FIELDS));
                foreach (self::FIELDS as $n => $field) {
                    MstRecruitmentFormFieldModel::createWithKode([
                        ...$field,
                        'kode_section' => $section,
                        'wajib' => false,
                        'sistem' => false,
                        'lebar' => 'half',
                        'urutan' => $after + $n + 1,
                        'aktif' => true,
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        MstRecruitmentFormFieldModel::whereIn('binding', array_column(self::FIELDS, 'binding'))->delete();
        Schema::table('trn_candidate_detail', function (Blueprint $table) {
            $table->dropColumn(['fakultas', 'pendidikan_tertinggi']);
        });
    }
};
