<?php

use App\Enums\CnbComponent;
use App\Enums\CnbType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C&B form lines are defined by the form template (spec docs/superpowers/specs/2026-11-18-cnb-form-from-template-design.md).
 * mst_recruitment_form_field gains, for C&B lines (binding cnb_item.<key>):
 * - kode_komponen_gaji: the payroll salary component the line stands for (payroll.mst_komponen_gaji.kode), nullable.
 * - cnb_isian: how the line is filled in.
 * - cnb_berulang: an "other" line the candidate repeats (up to 7) and names.
 * - cnb_basis_default: the nett/gross hint per line, [{current, expected}].
 * The C&B lines of the existing templates get the values today's fixed list (App\Enums\CnbComponent) gives them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mst_recruitment_form_field', function (Blueprint $table) {
            $table->string('kode_komponen_gaji', 10)->nullable()->after('binding')
                ->comment('C&B line: payroll salary component (payroll.mst_komponen_gaji.kode)');
            $table->enum('cnb_isian', ['amount', 'ya_tidak', 'hari', 'teks', 'ya_tidak_teks', 'ya_tidak_amount_tenor'])->nullable()
                ->after('kode_komponen_gaji')->comment('C&B line: how it is filled in');
            $table->boolean('cnb_berulang')->nullable()->after('cnb_isian')
                ->comment('C&B line: 1 = an other line the candidate repeats (up to 7) and names');
            $table->json('cnb_basis_default')->nullable()->after('cnb_berulang')
                ->comment('C&B line: nett/gross hint per line [{current, expected}]');
        });

        foreach (CnbComponent::cases() as $component) {
            DB::table('mst_recruitment_form_field')->where('binding', 'cnb_item.' . $component->value)->update([
                'cnb_isian' => self::isian($component),
                'cnb_berulang' => $component->maxLines() > 1,
                'cnb_basis_default' => $component->defaultBasis() === null ? null : json_encode($component->defaultBasis()),
            ]);
        }
    }

    /** Today's type and extra columns of a line, as one input type. */
    private static function isian(CnbComponent $component): string
    {
        return match (true) {
            $component === CnbComponent::KendaraanOperasional => 'ya_tidak_teks',
            $component === CnbComponent::CarOwnershipProgram => 'ya_tidak_amount_tenor',
            default => match ($component->type()) {
                CnbType::Amount => 'amount',
                CnbType::YaTidak => 'ya_tidak',
                CnbType::Hari => 'hari',
                CnbType::Teks => 'teks',
            },
        };
    }

    public function down(): void
    {
        Schema::table('mst_recruitment_form_field', function (Blueprint $table) {
            $table->dropColumn(['kode_komponen_gaji', 'cnb_isian', 'cnb_berulang', 'cnb_basis_default']);
        });
    }
};
