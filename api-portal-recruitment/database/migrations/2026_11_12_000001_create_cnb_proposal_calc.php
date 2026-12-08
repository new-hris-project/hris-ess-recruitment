<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The C&B proposal sheet (spec 2026-11-12-cnb-proposal-calculation-design.md): one calculation per offer proposal version,
 * its lines (payroll components, CURRENT and PROPOSAL), and the master that maps the lines of the candidate's C&B form onto
 * payroll components. Payroll codes (kode_komponen_gaji, kode_template_gaji, kode_bpjs_*) point at payroll_2026 and have no
 * foreign key: that database is not ours.
 */
return new class extends Migration
{
    private const FORM_COMPONENTS = [
        'gaji_pokok', 'tunjangan_kinerja_jabatan', 'tunjangan_makan', 'tunjangan_transportasi', 'tunjangan_komunikasi',
        'tunjangan_pajak', 'lembur', 'tunjangan_lainnya', 'thr', 'bonus', 'bantuan_perjalanan_cuti', 'tunjangan_cuti',
        'bpjs_ketenagakerjaan', 'bpjs_kesehatan', 'medical_rawat_jalan', 'rawat_inap_tarif_kamar', 'rawat_inap_batas_klaim',
        'asuransi', 'hari_cuti', 'kendaraan_operasional', 'car_ownership_program', 'benefit_lainnya',
    ];

    private function base(Blueprint $table, string $comment): void
    {
        $table->engine = 'InnoDB';
        $table->charset = 'utf8mb4';
        $table->collation = 'utf8mb4_general_ci';
        $table->comment($comment);
    }

    private function audit(Blueprint $table, string $name): void
    {
        $table->dateTime('created_at')->nullable();
        $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        $table->dateTime('updated_at')->nullable();
        $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        foreach (['created_by', 'updated_by'] as $column) {
            $this->toHrMaster($table, $column, 'mst_biodata', 'nik', "FK_{$name}_{$column}_to_biodata");
        }
    }

    private function toHrMaster(Blueprint $table, string $column, string $master, string $key, string $name): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');
        $table->foreign($column, $name)->references($key)->on("{$hrMaster}.{$master}")->onUpdate('cascade');
    }

    public function up(): void
    {
        Schema::create('mst_cnb_komponen_payroll', function (Blueprint $table) {
            $this->base($table, 'Which payroll component a line of the C&B form lands on when the proposal sheet is filled (CURRENT and the PROPOSAL pre-fill)');
            $table->id();
            $table->enum('kode_komponen', self::FORM_COMPONENTS)->comment('Line of the C&B form (CnbComponent)');
            $table->unsignedTinyInteger('urutan')->default(1)->comment('Line number; 1 to 7 on tunjangan_lainnya, else 1');
            $table->string('kode_komponen_gaji', 5)->comment('payroll_2026.mst_komponen_gaji.kode, e.g. I01 (no foreign key: not our database)');
            $table->enum('periode', ['bulanan', 'tahunan'])->default('bulanan')->comment('Monthly or annual cash');
            $table->enum('peran', ['thr', 'bpc'])->nullable()->comment('The THR / BPC line: each has its own tax row on the sheet');
            $this->audit($table, 'mst_cnb_komponen_payroll');

            $table->unique(['kode_komponen', 'urutan'], 'unique_mst_cnb_komponen_payroll_by_line');
        });

        Schema::create('trn_offering_proposal_calc', function (Blueprint $table) {
            $this->base($table, 'The payroll calculation of one offer proposal version (C&B proposal sheet): choices and the stored result');
            $table->id();
            $table->unsignedBigInteger('id_offering_proposal')->unique('unique_trn_offering_proposal_calc_by_proposal')->comment('FK to trn_offering_proposal.id');
            $table->string('kode_template_gaji', 10)->nullable()->comment('payroll_2026.mst_template_gaji.kode');
            $table->string('kode_bpjs_tk', 20)->nullable()->comment('payroll_2026.mst_bpjs_tk.kode');
            $table->string('kode_bpjs_kes', 5)->nullable()->comment('payroll_2026.mst_bpjs_kes.kode');
            $table->string('kode_tipe_ptkp', 5)->nullable()->comment('Tax status, FK to hr_master.mst_tipe_ptkp.kode; copied from the C&B form');
            $table->text('benefit_current')->nullable()->comment('Other benefits, CURRENT column (plain text)');
            $table->text('benefit_proposal')->nullable()->comment('Other benefits, PROPOSAL column (plain text)');
            $table->json('hasil')->nullable()->comment('Snapshot of the last calculation: bases, rates, caps, TER, totals, variance, unmapped form lines');
            $table->dateTime('dihitung_at')->nullable()->comment('When hasil was made; null = stale or never calculated');
            $this->audit($table, 'trn_offering_proposal_calc');

            $table->foreign('id_offering_proposal', 'FK_trn_offering_proposal_calc_to_proposal')->references('id')->on('trn_offering_proposal')->cascadeOnDelete();
            $this->toHrMaster($table, 'kode_tipe_ptkp', 'mst_tipe_ptkp', 'kode', 'FK_trn_offering_proposal_calc_kode_tipe_ptkp_to_ptkp');
        });

        Schema::create('trn_offering_proposal_calc_item', function (Blueprint $table) {
            $this->base($table, 'Lines of the proposal sheet: one payroll component per side');
            $table->id();
            $table->unsignedBigInteger('id_calc')->comment('FK to trn_offering_proposal_calc.id');
            $table->string('kode_komponen_gaji', 5)->comment('payroll_2026.mst_komponen_gaji.kode, e.g. I01');
            $table->enum('sisi', ['current', 'proposal']);
            $table->enum('periode', ['bulanan', 'tahunan'])->default('bulanan');
            $table->enum('peran', ['thr', 'bpc'])->nullable();
            $table->enum('basis', ['nett', 'gross'])->default('gross');
            $table->decimal('jumlah', 15, 2)->default(0)->comment('Rupiah, as typed (a deduction is entered negative)');
            $this->audit($table, 'trn_offering_proposal_calc_item');

            $table->unique(['id_calc', 'kode_komponen_gaji', 'sisi'], 'unique_trn_offering_proposal_calc_item_by_line');
            $table->foreign('id_calc', 'FK_trn_offering_proposal_calc_item_to_calc')->references('id')->on('trn_offering_proposal_calc')->cascadeOnDelete();
        });

        // The only mapping we are sure of: the BPJS formulas start with I01 (Basic Salary). Payroll fills in the rest, and the
        // codes of the THR and BPC lines (TODO: I57 is "THR" in mst_komponen_gaji; no obvious BPC code).
        DB::table('mst_cnb_komponen_payroll')->insert([
            'kode_komponen' => 'gaji_pokok', 'urutan' => 1, 'kode_komponen_gaji' => 'I01', 'periode' => 'bulanan', 'created_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_offering_proposal_calc_item');
        Schema::dropIfExists('trn_offering_proposal_calc');
        Schema::dropIfExists('mst_cnb_komponen_payroll');
    }
};
