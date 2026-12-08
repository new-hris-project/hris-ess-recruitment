<?php

use App\Enums\CnbComponent;
use App\Support\RecruitmentFormCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * trn_candidate_cnb_item lines follow the candidate's C&B form template (spec 2026-11-18-cnb-form-from-template-design.md):
 * - kode_field: the template line (the old kode_komponen value for existing lines), replacing the kode_komponen enum.
 * - kode_komponen_gaji: the payroll component of that template line (empty until HR maps it).
 * - nama_komponen: the template line's label, or the name the candidate gave an "other" line. The names of other lines move out
 *   of keterangan (tunjangan lainnya / tahunan lainnya) and nama (benefit lainnya).
 * Expand step only: the old kode_komponen (now nullable) and nama stay, so the API already deployed on the same database keeps
 * working. A later migration (after the code reading kode_field is deployed) fills any line saved meanwhile, drops them and
 * makes kode_field / nama_komponen required with the unique key on kode_field.
 */
return new class extends Migration
{
    /** Old components whose line name sat in keterangan. */
    private const NAME_IN_KETERANGAN = ['tunjangan_lainnya', 'tunjangan_tahunan_lainnya'];

    public function up(): void
    {
        Schema::table('trn_candidate_cnb_item', function (Blueprint $table) {
            $table->string('kode_field', 50)->nullable()->after('id_candidate_cnb')->comment('The C&B form template line (mst_recruitment_form_field.kode_field)');
            $table->string('kode_komponen_gaji', 10)->nullable()->after('kode_field')->comment('Payroll salary component of the line, from the template');
            $table->string('nama_komponen', 150)->nullable()->after('kode_komponen_gaji')->comment('Template label, or the candidate\'s name for an other line');
        });

        $templateLines = $this->templateLines();
        foreach (DB::table('trn_candidate_cnb_item as i')->join('trn_candidate_cnb as c', 'c.id', '=', 'i.id_candidate_cnb')
            ->select('i.id', 'i.kode_komponen', 'i.nama', 'i.keterangan', 'c.kode_candidate')->orderBy('i.id')->get() as $item) {
            $line = $templateLines[$item->kode_candidate][$item->kode_komponen] ?? null;
            $label = $line?->label ?? RecruitmentFormCatalog::cnbLabel(CnbComponent::from($item->kode_komponen));
            $update = ['kode_field' => $item->kode_komponen, 'kode_komponen_gaji' => $line?->kode_komponen_gaji, 'nama_komponen' => $label];
            if (in_array($item->kode_komponen, self::NAME_IN_KETERANGAN, true)) {
                // keterangan stays until the contract step: the deployed API still reads the name there
                $update['nama_komponen'] = filled($item->keterangan) ? $item->keterangan : $label;
            } elseif ($item->kode_komponen === 'benefit_lainnya') {
                $update['nama_komponen'] = filled($item->nama) ? $item->nama : $label;
            }
            DB::table('trn_candidate_cnb_item')->where('id', $item->id)->update($update);
        }

        // a line added in a template later has no old component
        DB::statement('ALTER TABLE trn_candidate_cnb_item MODIFY kode_komponen ' . self::componentEnum() . ' NULL');
    }

    private static function componentEnum(): string
    {
        return 'ENUM(' . implode(',', array_map(fn(CnbComponent $c) => "'{$c->value}'", CnbComponent::cases())) . ')';
    }

    /**
     * [kode_candidate => [field key => {label, kode_komponen_gaji}]]: the C&B line fields of each candidate's C&B form template.
     *
     * @return array<string, array<string, object>>
     */
    private function templateLines(): array
    {
        $rows = DB::table('trn_candidate_form as cf')
            ->join('mst_recruitment_form_section as s', 's.kode_form', '=', 'cf.kode_form')
            ->join('mst_recruitment_form_field as f', 'f.kode_section', '=', 's.kode')
            ->where('cf.jenis_form', 'cnb_form')
            ->where('f.binding', 'like', 'cnb_item.%')
            ->select('cf.kode_candidate', 'f.binding', 'f.label', 'f.kode_komponen_gaji')
            ->get();
        $lines = [];
        foreach ($rows as $row) {
            $lines[$row->kode_candidate][substr($row->binding, strlen('cnb_item.'))] = $row;
        }

        return $lines;
    }

    /** Lines without an old component (added in a template later) are deleted. */
    public function down(): void
    {
        DB::table('trn_candidate_cnb_item')->whereNull('kode_komponen')->delete();
        DB::statement('ALTER TABLE trn_candidate_cnb_item MODIFY kode_komponen ' . self::componentEnum() . ' NOT NULL');
        Schema::table('trn_candidate_cnb_item', function (Blueprint $table) {
            $table->dropColumn(['kode_field', 'kode_komponen_gaji', 'nama_komponen']);
        });
    }
};
