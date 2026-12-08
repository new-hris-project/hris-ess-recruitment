<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The C&B form belongs to the candidate, not to an offering attempt (spec 2026-11-11-cnb-form-design.md). The three tables bound
 * to trn_offering are dropped and replaced by trn_candidate_cnb (+ _item, + _payslip). Nothing is copied over (the user's call):
 * run `php artisan recruitment:reset-dummy` first. The migration refuses to run while the old tables still hold rows, so test
 * data is never dropped by accident. down() brings the old tables back, empty.
 */
return new class extends Migration
{
    private const OLD_COMPONENTS = [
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
        // refuse to drop test data nobody cleaned up
        foreach (['trn_offering_payslip', 'trn_offering_cnb_item', 'trn_offering_cnb'] as $old) {
            if (Schema::hasTable($old) && DB::table($old)->exists()) {
                throw new RuntimeException("$old still has rows. Run `php artisan recruitment:reset-dummy` first, then migrate again.");
            }
        }

        Schema::dropIfExists('trn_offering_payslip');
        Schema::dropIfExists('trn_offering_cnb_item');
        Schema::dropIfExists('trn_offering_cnb');

        Schema::create('trn_candidate_cnb', function (Blueprint $table) {
            $this->base($table, "The candidate's C&B form (current and expected pay); one per candidate, a template form of the process");
            $table->id();
            $table->string('kode_candidate', 14)->unique('unique_trn_candidate_cnb_by_candidate')->comment('FK to trn_candidate.kode');
            $table->string('kode_tipe_ptkp', 5)->nullable()->comment('Tax status, FK to hr_master.mst_tipe_ptkp.kode');
            $table->string('posisi_saat_ini', 150)->nullable();
            $table->string('perusahaan_saat_ini', 150)->nullable();
            $table->decimal('thp_saat_ini', 15, 2)->nullable()->comment('Take-home pay per month, nett');
            $table->decimal('thp_diharapkan', 15, 2)->nullable()->comment('Expected take-home pay per month, nett');
            $table->dateTime('submitted_at')->nullable()->comment('Set on submit (locks the form); cleared when HR rejects it');
            $this->audit($table, 'trn_candidate_cnb');

            $table->foreign('kode_candidate', 'FK_trn_candidate_cnb_to_candidate')
                ->references('kode')->on('trn_candidate')->onUpdate('cascade');
            $this->toHrMaster($table, 'kode_tipe_ptkp', 'mst_tipe_ptkp', 'kode', 'FK_trn_candidate_cnb_kode_tipe_ptkp_to_ptkp');
        });

        Schema::create('trn_candidate_cnb_item', function (Blueprint $table) {
            $this->base($table, 'Lines of a C&B form: one row per component, side and (Tunjangan lainnya) line number');
            $table->id();
            $table->unsignedBigInteger('id_candidate_cnb')->comment('FK to trn_candidate_cnb.id');
            $table->enum('kode_komponen', self::OLD_COMPONENTS);
            $table->enum('sisi', ['current', 'expected']);
            $table->unsignedTinyInteger('urutan')->default(1)->comment('Line number; 1 to 7 on tunjangan_lainnya, else 1');
            $table->enum('basis', ['nett', 'gross'])->nullable()->comment('amount lines');
            $table->decimal('jumlah', 15, 2)->nullable()->comment('amount lines, Rupiah; plafon on car_ownership_program');
            $table->boolean('ya_tidak')->nullable()->comment('yes/no lines');
            $table->unsignedSmallInteger('hari')->nullable()->comment('days lines');
            $table->unsignedSmallInteger('tenor_tahun')->nullable()->comment('car_ownership_program tenor, years');
            $table->text('keterangan')->nullable()->comment('Name of a Tunjangan lainnya line, vehicle type/plafon, or Benefit lainnya text');
            $this->audit($table, 'trn_candidate_cnb_item');

            $table->unique(['id_candidate_cnb', 'kode_komponen', 'sisi', 'urutan'], 'unique_trn_candidate_cnb_item_by_line');
            $table->foreign('id_candidate_cnb', 'FK_trn_candidate_cnb_item_to_cnb')->references('id')->on('trn_candidate_cnb');
        });

        Schema::create('trn_candidate_cnb_payslip', function (Blueprint $table) {
            $this->base($table, "The candidate's pay slips for the C&B form (at most 3)");
            $table->id();
            $table->unsignedBigInteger('id_candidate_cnb')->index('index_trn_candidate_cnb_payslip_by_cnb')->comment('FK to trn_candidate_cnb.id');
            $table->string('file_url', 255)->nullable()->comment('Path of the pay slip on the offering disk');
            $table->string('file_nama_file', 255)->nullable()->comment('Original file name, used for downloads');
            $table->dateTime('file_uploaded_at')->nullable();
            $this->audit($table, 'trn_candidate_cnb_payslip');

            $table->foreign('id_candidate_cnb', 'FK_trn_candidate_cnb_payslip_to_cnb')->references('id')->on('trn_candidate_cnb');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_candidate_cnb_payslip');
        Schema::dropIfExists('trn_candidate_cnb_item');
        Schema::dropIfExists('trn_candidate_cnb');

        // the offering-bound tables as 2026_10_18_000004_create_offering.php made them, empty
        Schema::create('trn_offering_cnb', function (Blueprint $table) {
            $this->base($table, "The candidate's C&B form (current and expected pay) for one offering");
            $table->id();
            $table->unsignedBigInteger('id_offering')->unique('unique_trn_offering_cnb_by_offering')->comment('FK to trn_offering.id');
            $table->string('kode_tipe_ptkp', 5)->nullable()->comment('Tax status, FK to hr_master.mst_tipe_ptkp.kode');
            $table->string('posisi_saat_ini', 150)->nullable();
            $table->string('perusahaan_saat_ini', 150)->nullable();
            $table->decimal('thp_saat_ini', 15, 2)->nullable()->comment('Take-home pay per month, nett');
            $table->decimal('thp_diharapkan', 15, 2)->nullable()->comment('Expected take-home pay per month, nett');
            $table->dateTime('submitted_at')->nullable()->comment('Set on submit (locks the form); cleared when HR reopens it');
            $this->audit($table, 'trn_offering_cnb');

            $table->foreign('id_offering', 'FK_trn_offering_cnb_to_offering')->references('id')->on('trn_offering');
            $this->toHrMaster($table, 'kode_tipe_ptkp', 'mst_tipe_ptkp', 'kode', 'FK_trn_offering_cnb_kode_tipe_ptkp_to_ptkp');
        });

        Schema::create('trn_offering_cnb_item', function (Blueprint $table) {
            $this->base($table, 'Lines of a C&B form: one row per component and side');
            $table->id();
            $table->unsignedBigInteger('id_offering_cnb')->comment('FK to trn_offering_cnb.id');
            $table->enum('kode_komponen', self::OLD_COMPONENTS);
            $table->enum('sisi', ['current', 'expected']);
            $table->enum('basis', ['nett', 'gross'])->nullable()->comment('amount lines');
            $table->decimal('jumlah', 15, 2)->nullable()->comment('amount lines, Rupiah');
            $table->boolean('ya_tidak')->nullable()->comment('yes/no lines');
            $table->unsignedSmallInteger('hari')->nullable()->comment('days lines');
            $table->text('keterangan')->nullable()->comment('Tunjangan Lainnya description, or Benefit Lainnya text');
            $this->audit($table, 'trn_offering_cnb_item');

            $table->unique(['id_offering_cnb', 'kode_komponen', 'sisi'], 'unique_trn_offering_cnb_item_by_cnb_komponen_sisi');
            $table->foreign('id_offering_cnb', 'FK_trn_offering_cnb_item_to_cnb')->references('id')->on('trn_offering_cnb');
        });

        Schema::create('trn_offering_payslip', function (Blueprint $table) {
            $this->base($table, "The candidate's pay slips for one offering (at most 3)");
            $table->id();
            $table->unsignedBigInteger('id_offering')->index('index_trn_offering_payslip_by_offering')->comment('FK to trn_offering.id');
            $table->string('file_url', 255)->nullable()->comment('Path of the pay slip on the offering disk');
            $table->string('file_nama_file', 255)->nullable()->comment('Original file name, used for downloads');
            $table->dateTime('file_uploaded_at')->nullable();
            $this->audit($table, 'trn_offering_payslip');

            $table->foreign('id_offering', 'FK_trn_offering_payslip_to_offering')->references('id')->on('trn_offering');
        });
    }
};
