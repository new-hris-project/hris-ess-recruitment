<?php

use App\Enums\CnbComponent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contract step of the C&B form by template (spec 2026-11-18-cnb-form-from-template-design.md), run once the API no longer writes
 * the old columns: the names of the old "other" amount lines leave keterangan (they are in nama_komponen), kode_komponen and nama are
 * dropped, kode_field / nama_komponen become required, and the line's unique key moves to kode_field
 * (unique_trn_candidate_cnb_item_by_field, added before the old key is dropped: that one also serves the foreign key).
 */
return new class extends Migration
{
    private const NAME_IN_KETERANGAN = ['tunjangan_lainnya', 'tunjangan_tahunan_lainnya'];

    public function up(): void
    {
        // lines a pre-contract build saved after the expand step
        DB::table('trn_candidate_cnb_item')->whereNull('kode_field')->update(['kode_field' => DB::raw('kode_komponen')]);
        DB::table('trn_candidate_cnb_item')->whereNull('nama_komponen')->whereIn('kode_field', self::NAME_IN_KETERANGAN)
            ->update(['nama_komponen' => DB::raw('keterangan')]);
        DB::table('trn_candidate_cnb_item')->whereNull('nama_komponen')->where('kode_field', 'benefit_lainnya')
            ->update(['nama_komponen' => DB::raw('nama')]);
        DB::table('trn_candidate_cnb_item')->whereNull('nama_komponen')->update(['nama_komponen' => DB::raw('kode_field')]);

        DB::table('trn_candidate_cnb_item')->whereIn('kode_field', self::NAME_IN_KETERANGAN)->update(['keterangan' => null]);

        DB::statement("ALTER TABLE trn_candidate_cnb_item MODIFY kode_field VARCHAR(50) NOT NULL COMMENT 'The C&B form template line (mst_recruitment_form_field.kode_field)'");
        DB::statement("ALTER TABLE trn_candidate_cnb_item MODIFY nama_komponen VARCHAR(150) NOT NULL COMMENT 'Template label, or the candidate''s name for an other line'");
        // the new key first: the old one also serves the foreign key on id_candidate_cnb, so it can only go once another index has it
        Schema::table('trn_candidate_cnb_item', function (Blueprint $table) {
            $table->unique(['id_candidate_cnb', 'kode_field', 'sisi', 'urutan'], 'unique_trn_candidate_cnb_item_by_field');
        });
        Schema::table('trn_candidate_cnb_item', function (Blueprint $table) {
            $table->dropUnique('unique_trn_candidate_cnb_item_by_line');
            $table->dropColumn(['kode_komponen', 'nama']);
        });
    }

    /** Back to the expand state: the old columns refilled from the new ones (a line with no old component keeps kode_komponen empty). */
    public function down(): void
    {
        $list = implode(',', array_map(fn(CnbComponent $c) => "'{$c->value}'", CnbComponent::cases()));
        DB::statement("ALTER TABLE trn_candidate_cnb_item ADD kode_komponen ENUM($list) NULL AFTER id_candidate_cnb");
        Schema::table('trn_candidate_cnb_item', function (Blueprint $table) {
            $table->string('nama', 150)->nullable()->after('tenor_tahun')->comment('Name of a Benefit lainnya line');
        });
        $components = array_map(fn(CnbComponent $c) => $c->value, CnbComponent::cases());
        DB::table('trn_candidate_cnb_item')->whereIn('kode_field', $components)->update(['kode_komponen' => DB::raw('kode_field')]);
        DB::table('trn_candidate_cnb_item')->whereIn('kode_field', self::NAME_IN_KETERANGAN)->update(['keterangan' => DB::raw('nama_komponen')]);
        DB::table('trn_candidate_cnb_item')->where('kode_field', 'benefit_lainnya')->update(['nama' => DB::raw('nama_komponen')]);
        Schema::table('trn_candidate_cnb_item', function (Blueprint $table) {
            $table->unique(['id_candidate_cnb', 'kode_komponen', 'sisi', 'urutan'], 'unique_trn_candidate_cnb_item_by_line');
        });
        Schema::table('trn_candidate_cnb_item', function (Blueprint $table) {
            $table->dropUnique('unique_trn_candidate_cnb_item_by_field');
        });
    }
};
