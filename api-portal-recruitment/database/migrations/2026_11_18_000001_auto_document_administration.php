<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Document administration without HR's request: the documents come from the candidate's Administration Form template.
 * - trn_document_administration_item.wajib: an optional document never holds the step back.
 * - mst_dokumen.syarat gains menikah (required only when the candidate is married, else optional); Akta Nikah uses it.
 * - The document fields of every Administration Form template whose document was pre-ticked before (selalu,
 *   berpengalaman) become wajib, so candidates are asked for the same documents as HR's old suggestion.
 */
return new class extends Migration
{
    private function setSyarat(array $values): void
    {
        $list = implode(',', array_map(fn($v) => "'$v'", $values));
        DB::statement("ALTER TABLE mst_dokumen MODIFY syarat ENUM($list) NOT NULL DEFAULT 'manual' COMMENT 'selalu = every candidate, berpengalaman = not a fresh graduate, menikah = required when married, manual = as the form template says'");
    }

    /** Document fields of the Administration Form templates whose document has one of $syarat. */
    private function templateFields(array $syarat)
    {
        return DB::table('mst_recruitment_form_field as f')
            ->join('mst_recruitment_form_section as s', 's.kode', '=', 'f.kode_section')
            ->join('mst_recruitment_form as m', 'm.kode', '=', 's.kode_form')
            ->join('mst_dokumen as d', DB::raw("CONCAT('document.', d.kode)"), '=', 'f.binding')
            ->where('m.jenis_form', 'administration_form')
            ->whereIn('d.syarat', $syarat);
    }

    public function up(): void
    {
        Schema::table('trn_document_administration_item', function (Blueprint $table) {
            $table->boolean('wajib')->default(true)->after('kode_dokumen')
                ->comment('Required to pass the step; an optional document may stay empty');
        });

        $this->setSyarat(['selalu', 'berpengalaman', 'menikah', 'manual']);
        DB::table('mst_dokumen')->where('kode', 'AKTA_NIKAH')->update(['syarat' => 'menikah']);

        $this->templateFields(['selalu', 'berpengalaman'])->update(['f.wajib' => true]);
    }

    public function down(): void
    {
        $this->templateFields(['selalu', 'berpengalaman'])->update(['f.wajib' => false]);

        DB::table('mst_dokumen')->where('syarat', 'menikah')->update(['syarat' => 'manual']);
        $this->setSyarat(['selalu', 'berpengalaman', 'manual']);

        Schema::table('trn_document_administration_item', function (Blueprint $table) {
            $table->dropColumn('wajib');
        });
    }
};
