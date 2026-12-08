<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Document administration step.
 * - mst_dokumen: document types HR can ask for, seeded with the flowchart's list. syarat says when the suggestion
 *   pre-ticks one (selalu, berpengalaman = not a fresh graduate, manual = HR decides).
 * - trn_document_administration: one request to a candidate; the latest decides the step.
 * - trn_document_administration_item: one requested document, uploaded by the candidate (or HR) and reviewed by HR.
 */
return new class extends Migration
{
    private const SEED = [
        ['NPWP', 'NPWP', 'selalu', 'Kartu NPWP, terbaca jelas.'],
        ['REKENING', 'Fotokopi buku tabungan', 'selalu', 'Halaman depan buku tabungan yang menunjukkan nama dan nomor rekening.'],
        ['KTP', 'KTP', 'selalu', 'KTP yang masih berlaku, terbaca jelas.'],
        ['KK', 'Kartu Keluarga', 'selalu', 'Kartu Keluarga terbaru.'],
        ['AKTA_LAHIR', 'Akta Lahir', 'selalu', 'Akta kelahiran.'],
        ['AKTA_NIKAH', 'Akta Nikah', 'manual', 'Akta nikah / buku nikah.'],
        ['IJAZAH', 'Ijazah', 'selalu', 'Ijazah pendidikan terakhir.'],
        ['TRANSKRIP', 'Transkrip nilai', 'selalu', 'Transkrip nilai pendidikan terakhir.'],
        ['PAKLARING', 'Paklaring / surat keterangan kerja', 'berpengalaman', 'Surat keterangan kerja (paklaring) dari perusahaan sebelumnya.'],
        ['BPJS_KES', 'Kartu BPJS Kesehatan', 'manual', 'Kartu BPJS Kesehatan, jika sudah punya.'],
        ['BPJS_TK', 'Kartu BPJS Ketenagakerjaan', 'manual', 'Kartu BPJS Ketenagakerjaan, jika sudah punya.'],
    ];

    private function base(Blueprint $table): void
    {
        $table->engine = 'InnoDB';
        $table->charset = 'utf8mb4';
        $table->collation = 'utf8mb4_general_ci';
    }

    private function audit(Blueprint $table, string $name): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        $table->dateTime('created_at')->nullable();
        $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        $table->dateTime('updated_at')->nullable();
        $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        foreach (['created_by', 'updated_by'] as $column) {
            $table->foreign($column, "FK_{$name}_{$column}_to_biodata")
                ->references('nik')->on("{$hrMaster}.mst_biodata")
                ->onUpdate('cascade');
        }
    }

    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::create('mst_dokumen', function (Blueprint $table) {
            $this->base($table);
            $table->comment('Document types HR can ask a candidate for');

            $table->string('kode', 10)->primary();
            $table->string('nama', 100);
            $table->text('deskripsi')->nullable()->comment('Instructions shown to the candidate');
            $table->enum('syarat', ['selalu', 'berpengalaman', 'manual'])->default('manual')
                ->comment('When the suggestion pre-ticks it: always, not a fresh graduate, or never');
            $table->boolean('aktif')->default(true);
            $this->audit($table, 'mst_dokumen');
        });

        Schema::create('trn_document_administration', function (Blueprint $table) {
            $this->base($table);
            $table->comment('Document requests to a candidate; the latest decides the step');

            $table->id();
            $table->string('kode_candidate', 14)->index('index_trn_document_administration_by_kode_candidate')->comment('FK to trn_candidate.kode');
            $table->dateTime('deadline')->nullable()->comment('Shown to the candidate only; blocks nothing');
            $table->enum('status', ['open', 'passed', 'failed', 'cancelled'])
                ->default('open')->index('index_trn_document_administration_by_status');
            $table->text('alasan_gagal')->nullable()->comment('Why HR failed it; never shown to the candidate');
            $table->dateTime('closed_at')->nullable()->comment('When it passed, failed or was cancelled');
            $this->audit($table, 'trn_document_administration');

            $table->foreign('kode_candidate', 'FK_trn_document_administration_kode_candidate_to_candidate')
                ->references('kode')->on('trn_candidate')
                ->onUpdate('cascade');
        });

        Schema::create('trn_document_administration_item', function (Blueprint $table) use ($hrMaster) {
            $this->base($table);
            $table->comment('Documents asked for in a document request');

            $table->id();
            $table->unsignedBigInteger('id_document_administration')->comment('FK to trn_document_administration.id');
            $table->string('kode_dokumen', 10)->comment('FK to mst_dokumen.kode');
            $table->enum('status', ['requested', 'uploaded', 'approved', 'rejected'])
                ->default('requested')->index('index_trn_document_administration_item_by_status');
            $table->string('file_url', 255)->nullable()->comment('Path on the document_administration disk');
            $table->string('nama_file', 255)->nullable()->comment('Original file name, used for downloads');
            $table->dateTime('uploaded_at')->nullable()->comment('Last upload; approve/reject must send it back');
            $table->string('uploaded_by', 10)->nullable()->comment('Empty when the candidate uploaded; FK to hr_master.mst_biodata.nik');
            $table->text('alasan_ditolak')->nullable()->comment('Latest rejection reason');
            $table->dateTime('reviewed_at')->nullable();
            $table->string('reviewed_by', 10)->nullable()->comment('FK to hr_master.mst_biodata.nik');
            $this->audit($table, 'trn_document_administration_item');

            $table->unique(['id_document_administration', 'kode_dokumen'], 'unique_trn_document_administration_item_by_request_dokumen');
            $table->foreign('id_document_administration', 'FK_trn_document_administration_item_to_request')
                ->references('id')->on('trn_document_administration');
            $table->foreign('kode_dokumen', 'FK_trn_document_administration_item_kode_dokumen_to_dokumen')
                ->references('kode')->on('mst_dokumen')
                ->onUpdate('cascade');
            foreach (['uploaded_by', 'reviewed_by'] as $column) {
                $table->foreign($column, "FK_trn_document_administration_item_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });

        $now = now(resolve('app_timezone'))->format('Y-m-d H:i:s');
        DB::table('mst_dokumen')->insert(array_map(fn($row) => [
            'kode' => $row[0], 'nama' => $row[1], 'syarat' => $row[2], 'deskripsi' => $row[3],
            'aktif' => true, 'created_at' => $now, 'updated_at' => $now,
        ], self::SEED));
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_document_administration_item');
        Schema::dropIfExists('trn_document_administration');
        Schema::dropIfExists('mst_dokumen');
    }
};
