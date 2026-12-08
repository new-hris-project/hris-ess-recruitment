<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offering step.
 * - mst_alasan.kategori: umum (existing reasons) or offering (reasons on the offering's bad paths).
 * - trn_offering: one attempt; the latest decides the step.
 * - trn_offering_cnb (+ _item, + trn_offering_payslip): the candidate's C&B form and pay slips.
 * - trn_offering_proposal (+ _allowance, + _history): versions of the offer, each also the offer letter's content.
 */
return new class extends Migration
{
    private const COMPONENTS = [
        'gaji_pokok', 'tunjangan_kinerja_jabatan', 'tunjangan_makan', 'tunjangan_transportasi', 'tunjangan_komunikasi',
        'tunjangan_pajak', 'lembur', 'tunjangan_lainnya', 'thr', 'bonus', 'bantuan_perjalanan_cuti', 'tunjangan_cuti',
        'bpjs_ketenagakerjaan', 'bpjs_kesehatan', 'medical_rawat_jalan', 'rawat_inap_tarif_kamar', 'rawat_inap_batas_klaim',
        'asuransi', 'hari_cuti', 'kendaraan_operasional', 'car_ownership_program', 'benefit_lainnya',
    ];

    private const PROPOSAL_STATUSES = [
        'draft', 'submitted', 'revision_requested', 'rejected', 'approved', 'negotiated', 'declined', 'offered', 'accepted',
    ];

    private const ACTIONS = [
        'submitted', 'approved', 'revision_requested', 'rejected', 'offered', 'negotiated', 'declined',
        'letter_uploaded', 'signed_uploaded', 'signed_approved', 'signed_rejected',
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

    private function file(Blueprint $table, string $prefix, string $what): void
    {
        $table->string("{$prefix}url", 255)->nullable()->comment("Path of the {$what} on the offering disk");
        $table->string("{$prefix}nama_file", 255)->nullable()->comment('Original file name, used for downloads');
        $table->dateTime("{$prefix}uploaded_at")->nullable();
    }

    public function up(): void
    {
        Schema::table('mst_alasan', function (Blueprint $table) {
            $table->enum('kategori', ['umum', 'offering'])->default('umum')->after('nama')
                ->comment('Which dropdown the reason belongs to');
        });

        Schema::create('trn_offering', function (Blueprint $table) {
            $this->base($table, 'Offering attempts of a candidate; the latest decides the step');
            $table->id();
            $table->string('kode_candidate', 14)->index('index_trn_offering_by_kode_candidate')->comment('FK to trn_candidate.kode');
            $table->enum('status', ['open', 'passed', 'failed', 'cancelled'])->default('open')->index('index_trn_offering_by_status');
            $table->dateTime('closed_at')->nullable()->comment('When it passed, failed or was cancelled');
            $this->audit($table, 'trn_offering');

            $table->foreign('kode_candidate', 'FK_trn_offering_kode_candidate_to_candidate')
                ->references('kode')->on('trn_candidate')->onUpdate('cascade');
        });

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
            $table->enum('kode_komponen', self::COMPONENTS);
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
            $this->file($table, 'file_', 'pay slip');
            $this->audit($table, 'trn_offering_payslip');

            $table->foreign('id_offering', 'FK_trn_offering_payslip_to_offering')->references('id')->on('trn_offering');
        });

        Schema::create('trn_offering_proposal', function (Blueprint $table) {
            $this->base($table, 'Versions of an offer; each is also the offer letter content');
            $table->id();
            $table->unsignedBigInteger('id_offering')->comment('FK to trn_offering.id');
            $table->unsignedSmallInteger('versi');
            $table->enum('status', self::PROPOSAL_STATUSES)->default('draft')->index('index_trn_offering_proposal_by_status');
            $table->string('kode_perusahaan', 5)->nullable()->comment('Also the letter header; FK to hr_master.mst_perusahaan.kode');
            $table->string('kode_posisi', 15)->nullable()->comment('FK to hr_master.mst_posisi.kode');
            $table->string('kode_tingkat_jabatan', 5)->nullable()->comment('Grade; FK to hr_master.mst_tingkat_jabatan.kode');
            $table->string('kode_tipe_karyawan', 5)->nullable()->comment('Employment status; FK to hr_master.mst_tipe_karyawan.kode');
            $table->unsignedSmallInteger('durasi_kontrak_bulan')->nullable();
            $table->string('kode_lokasi', 15)->nullable()->comment('FK to hr_master.mst_lokasi.kode');
            $table->string('nik_atasan', 10)->nullable()->comment('Report to; FK to hr_master.mst_biodata.nik');
            $table->date('tanggal_bergabung')->nullable()->comment('Join date');
            foreach (['gaji_pokok', 'tunjangan_prestasi', 'tunjangan_transport', 'medical_rawat_jalan', 'medical_rawat_inap'] as $money) {
                $table->decimal($money, 15, 2)->nullable()->comment('Rupiah, gross');
            }
            $table->text('catatan')->nullable()->comment('Internal notes');
            $this->file($table, 'letter_', 'offer letter (PDF); letter_uploaded_at is the letter date');
            $this->file($table, 'signed_', "candidate's signed letter");
            $table->enum('signed_status', ['uploaded', 'rejected', 'approved'])->nullable();
            $this->audit($table, 'trn_offering_proposal');

            $table->unique(['id_offering', 'versi'], 'unique_trn_offering_proposal_by_offering_versi');
            $table->foreign('id_offering', 'FK_trn_offering_proposal_to_offering')->references('id')->on('trn_offering');
            $this->toHrMaster($table, 'kode_perusahaan', 'mst_perusahaan', 'kode', 'FK_trn_offering_proposal_kode_perusahaan');
            $this->toHrMaster($table, 'kode_posisi', 'mst_posisi', 'kode', 'FK_trn_offering_proposal_kode_posisi');
            $this->toHrMaster($table, 'kode_tingkat_jabatan', 'mst_tingkat_jabatan', 'kode', 'FK_trn_offering_proposal_kode_tingkat_jabatan');
            $this->toHrMaster($table, 'kode_tipe_karyawan', 'mst_tipe_karyawan', 'kode', 'FK_trn_offering_proposal_kode_tipe_karyawan');
            $this->toHrMaster($table, 'kode_lokasi', 'mst_lokasi', 'kode', 'FK_trn_offering_proposal_kode_lokasi');
            $this->toHrMaster($table, 'nik_atasan', 'mst_biodata', 'nik', 'FK_trn_offering_proposal_nik_atasan');
        });

        Schema::create('trn_offering_proposal_allowance', function (Blueprint $table) {
            $this->base($table, 'Other allowances of a version: negosiasi (letter item 12) or mapping (letter A.5)');
            $table->id();
            $table->unsignedBigInteger('id_offering_proposal')->comment('FK to trn_offering_proposal.id');
            $table->enum('jenis', ['negosiasi', 'mapping']);
            $table->string('nama', 100);
            $table->decimal('jumlah', 15, 2)->comment('Rupiah, gross');
            $this->audit($table, 'trn_offering_proposal_allowance');

            $table->foreign('id_offering_proposal', 'FK_trn_offering_proposal_allowance_to_proposal')
                ->references('id')->on('trn_offering_proposal')->cascadeOnDelete();
        });

        Schema::create('trn_offering_proposal_history', function (Blueprint $table) {
            $this->base($table, 'Every action on a version, with its reason');
            $table->id();
            $table->unsignedBigInteger('id_offering_proposal')->index('index_trn_offering_proposal_history_by_proposal')->comment('FK to trn_offering_proposal.id');
            $table->enum('aksi', self::ACTIONS);
            $table->string('kode_alasan', 10)->nullable()->comment('FK to mst_alasan.kode');
            $table->text('catatan')->nullable();
            $table->string('nik', 10)->nullable()->comment('Who did it; empty for the candidate. FK to hr_master.mst_biodata.nik');
            $table->dateTime('created_at')->nullable();

            $table->foreign('id_offering_proposal', 'FK_trn_offering_proposal_history_to_proposal')
                ->references('id')->on('trn_offering_proposal');
            $table->foreign('kode_alasan', 'FK_trn_offering_proposal_history_kode_alasan_to_alasan')
                ->references('kode')->on('mst_alasan')->onUpdate('cascade');
            $this->toHrMaster($table, 'nik', 'mst_biodata', 'nik', 'FK_trn_offering_proposal_history_nik_to_biodata');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_offering_proposal_history');
        Schema::dropIfExists('trn_offering_proposal_allowance');
        Schema::dropIfExists('trn_offering_proposal');
        Schema::dropIfExists('trn_offering_payslip');
        Schema::dropIfExists('trn_offering_cnb_item');
        Schema::dropIfExists('trn_offering_cnb');
        Schema::dropIfExists('trn_offering');

        Schema::table('mst_alasan', function (Blueprint $table) {
            $table->dropColumn('kategori');
        });
    }
};
