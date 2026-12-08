<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C&B proposal versions (spec 2026-11-12-cnb-proposal-versions-design.md): replaces the payroll sheet that hung off an offer letter
 * version (trn_offering_proposal_calc, _calc_item and the form-to-component mapping mst_cnb_komponen_payroll, made by
 * 2026_11_12_000001) with versions per candidate: trn_cnb_proposal (one row per version), its component lines, its benefit rows and the
 * benefit master. The old tables are dropped WITH their rows (dummy / e2e data only).
 * Foreign keys point at payroll_2026 (components, template, BPJS) and hr_master_2026 (tax status, NIK): both databases are on the same
 * server and the DB user holds ALL privileges on them (checked 2026-11-12); we never write to them.
 */
return new class extends Migration
{
    private const BENEFITS = [
        'Medical Outpatient', 'Medical Inpatient', 'AD&D Insurance', 'Life Insurance', 'Leave', 'Home Leave Ticket', 'COP / ECP',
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
            $table->foreign($column, "FK_{$name}_{$column}_to_biodata")->references('nik')->on($this->hrMaster() . '.mst_biodata')->onUpdate('cascade');
        }
    }

    private function hrMaster(): string
    {
        return config('database.connections.hr_master_2026.database');
    }

    /** payroll_2026 with the server prefix, e.g. u1043214_payroll_2026 (the helper returns the name with a trailing dot). */
    private function payroll(): string
    {
        return resolve('db_prefix') . rtrim(resolve('db_payroll'), '.');
    }

    public function up(): void
    {
        Schema::dropIfExists('trn_offering_proposal_calc_item');
        Schema::dropIfExists('trn_offering_proposal_calc');
        Schema::dropIfExists('mst_cnb_komponen_payroll');

        Schema::create('mst_cnb_benefit', function (Blueprint $table) {
            $this->base($table, 'Benefit names payroll picks from on a C&B proposal (Medical Outpatient, Leave, ...)');
            $table->id();
            $table->string('nama', 100)->unique('unique_mst_cnb_benefit_by_nama');
            $table->unsignedSmallInteger('urutan')->default(0)->comment('Order on the sheet');
            $table->boolean('aktif')->default(true);
            $this->audit($table, 'mst_cnb_benefit');
        });
        foreach (self::BENEFITS as $index => $nama) {
            DB::table('mst_cnb_benefit')->insert(['nama' => $nama, 'urutan' => $index + 1, 'aktif' => 1, 'created_at' => now()]);
        }

        Schema::create('trn_cnb_proposal', function (Blueprint $table) {
            $this->base($table, 'C&B proposal: one row per version, a candidate has many (a new one after a VP HR rejection or a negotiation). Never overwritten');
            $table->id();
            $table->string('kode_candidate', 14)->comment('FK to trn_candidate.kode (not unique: many versions)');
            $table->unsignedInteger('versi')->comment('1, 2, 3 ... per candidate');
            $table->string('kode_template_gaji', 10)->nullable()->comment('FK to payroll.mst_template_gaji.kode');
            $table->string('kode_bpjs_tk', 20)->nullable()->comment('FK to payroll.mst_bpjs_tk.kode');
            $table->string('kode_bpjs_kes', 5)->nullable()->comment('FK to payroll.mst_bpjs_kes.kode');
            $table->string('kode_tipe_ptkp', 5)->nullable()->comment('Tax status, FK to hr_master.mst_tipe_ptkp.kode');
            $table->date('tanggal_berlaku')->nullable()->comment('The rates in force on this date are used');
            $table->json('hasil')->nullable()->comment('Everything the calculation produced, written at save: CURRENT and PROPOSAL values, BPJS, TER, variance, formulas, names, the finished sheet');
            $table->dateTime('dihitung_at')->nullable()->comment('When hasil was made; null = not calculated (something was missing)');
            $table->unsignedBigInteger('id_sumber')->nullable()->comment('The version this one was duplicated from');
            $this->audit($table, 'trn_cnb_proposal');

            $table->unique(['kode_candidate', 'versi'], 'unique_trn_cnb_proposal_by_version');
            $table->foreign('kode_candidate', 'FK_trn_cnb_proposal_to_candidate')->references('kode')->on('trn_candidate')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreign('id_sumber', 'FK_trn_cnb_proposal_to_sumber')->references('id')->on('trn_cnb_proposal')->nullOnDelete();
            $table->foreign('kode_template_gaji', 'FK_trn_cnb_proposal_to_template_gaji')->references('kode')->on($this->payroll() . '.mst_template_gaji')->onUpdate('cascade');
            $table->foreign('kode_bpjs_tk', 'FK_trn_cnb_proposal_to_bpjs_tk')->references('kode')->on($this->payroll() . '.mst_bpjs_tk')->onUpdate('cascade');
            $table->foreign('kode_bpjs_kes', 'FK_trn_cnb_proposal_to_bpjs_kes')->references('kode')->on($this->payroll() . '.mst_bpjs_kes')->onUpdate('cascade');
            $table->foreign('kode_tipe_ptkp', 'FK_trn_cnb_proposal_to_tipe_ptkp')->references('kode')->on($this->hrMaster() . '.mst_tipe_ptkp')->onUpdate('cascade');
        });

        Schema::create('trn_cnb_proposal_item', function (Blueprint $table) {
            $this->base($table, 'Component lines of a C&B proposal version: each one is a payroll salary component, CURRENT or PROPOSAL side');
            $table->id();
            $table->unsignedBigInteger('id_cnb_proposal')->comment('FK to trn_cnb_proposal.id');
            $table->string('kode_komponen_gaji', 5)->comment('FK to payroll.mst_komponen_gaji.kode, e.g. I01: only a component that exists in payroll');
            $table->enum('sisi', ['current', 'proposal']);
            $table->enum('periode', ['bulanan', 'tahunan'])->default('bulanan');
            $table->enum('peran', ['thr', 'bpc'])->nullable()->comment('The THR / BPC line: each has its own tax row');
            $table->enum('basis', ['nett', 'gross'])->default('gross');
            $table->decimal('jumlah', 15, 2)->default(0)->comment('Rupiah, as typed (a deduction is entered negative)');
            $this->audit($table, 'trn_cnb_proposal_item');

            $table->unique(['id_cnb_proposal', 'kode_komponen_gaji', 'sisi'], 'unique_trn_cnb_proposal_item_by_line');
            $table->foreign('id_cnb_proposal', 'FK_trn_cnb_proposal_item_to_proposal')->references('id')->on('trn_cnb_proposal')->cascadeOnDelete();
            $table->foreign('kode_komponen_gaji', 'FK_trn_cnb_proposal_item_to_komponen_gaji')->references('kode')->on($this->payroll() . '.mst_komponen_gaji')->onUpdate('cascade');
        });

        Schema::create('trn_cnb_proposal_benefit', function (Blueprint $table) {
            $this->base($table, 'Benefit rows of a C&B proposal version (free text per side)');
            $table->id();
            $table->unsignedBigInteger('id_cnb_proposal')->comment('FK to trn_cnb_proposal.id');
            $table->unsignedBigInteger('id_benefit')->comment('FK to mst_cnb_benefit.id');
            $table->text('teks_current')->nullable()->comment('CURRENT column, e.g. "Max. Rp. XX mio / annum"');
            $table->text('teks_proposal')->nullable()->comment('PROPOSAL column, e.g. "12 HK"');
            $table->text('keterangan')->nullable()->comment('The sheet\'s remarks column');
            $this->audit($table, 'trn_cnb_proposal_benefit');

            $table->unique(['id_cnb_proposal', 'id_benefit'], 'unique_trn_cnb_proposal_benefit_by_benefit');
            $table->foreign('id_cnb_proposal', 'FK_trn_cnb_proposal_benefit_to_proposal')->references('id')->on('trn_cnb_proposal')->cascadeOnDelete();
            $table->foreign('id_benefit', 'FK_trn_cnb_proposal_benefit_to_benefit')->references('id')->on('mst_cnb_benefit');
        });
    }

    /** The new tables go; the old calc tables are NOT recreated (their rows were dummy data, and 2026_11_12_000001 is history). */
    public function down(): void
    {
        Schema::dropIfExists('trn_cnb_proposal_benefit');
        Schema::dropIfExists('trn_cnb_proposal_item');
        Schema::dropIfExists('trn_cnb_proposal');
        Schema::dropIfExists('mst_cnb_benefit');
    }
};
