<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The C&B form can sit on any step of a recruitment template (spec 2026-11-11-cnb-form-design.md), not only on the offering. The
 * form kinds were created with tahapan_diizinkan = ["offering"] (App\Support\RecruitmentFormCatalog::allowedSteps), so this clears it
 * on every C&B form (NULL = any step). Only new placements are affected: a recruitment template that already has the form on the
 * offering step keeps it there. The old description ("at the offering step") is replaced only where HR has not edited it.
 * down() puts the old limit back.
 */
return new class extends Migration
{
    private const OLD_TEXT = 'Filled in by the candidate at the offering step.';
    private const NEW_TEXT = 'Filled in by the candidate; HR confirms it before the offer proposal.';

    public function up(): void
    {
        DB::table('mst_recruitment_form')->where('jenis_form', 'cnb_form')->update(['tahapan_diizinkan' => null]);
        DB::table('mst_recruitment_form')->where('jenis_form', 'cnb_form')->where('deskripsi', self::OLD_TEXT)->update(['deskripsi' => self::NEW_TEXT]);
    }

    public function down(): void
    {
        DB::table('mst_recruitment_form')->where('jenis_form', 'cnb_form')->update(['tahapan_diizinkan' => json_encode(['offering'])]);
        DB::table('mst_recruitment_form')->where('jenis_form', 'cnb_form')->where('deskripsi', self::NEW_TEXT)->update(['deskripsi' => self::OLD_TEXT]);
    }
};
