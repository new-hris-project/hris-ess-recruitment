<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Details filled in when the candidate reaches the psychotest step. One row per trn_candidate.
 * Name, email and telephone are not repeated here (see trn_candidate). Lookup values reference hr_master_2026.
 * jenis_kelamin and jenjang have no master table, so they are enums.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_candidate_detail', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Candidate details for the psychotest step');

            $table->string('kode_candidate', 14)->primary()->comment('FK to trn_candidate.kode');

            // A. General information
            $table->enum('jenis_kelamin', ['L', 'P'])->nullable();
            $table->string('kewarganegaraan', 20)->nullable()->comment('FK to hr_master.mst_negara.kode');
            $table->string('tempat_lahir', 20)->nullable()->comment('FK to hr_master.mst_kota.kode');
            $table->date('tanggal_lahir')->nullable();
            $table->string('kode_status_pernikahan', 20)->nullable()->comment('FK to hr_master.mst_status_pernikahan.kode');
            $table->string('kode_agama', 20)->nullable()->comment('FK to hr_master.mst_agama.kode');
            $table->text('alamat_saat_ini')->nullable();
            $table->string('no_identitas', 30)->nullable()->comment('ID number (KTP)');
            $table->string('media_sosial', 255)->nullable();
            $table->decimal('tinggi_badan', 5, 1)->nullable()->comment('cm');
            $table->decimal('berat_badan', 5, 1)->nullable()->comment('kg');

            // C. Last formal education
            $table->enum('jenjang', ['SMA/SMK', 'D3', 'D4', 'S1', 'S2', 'S3'])->nullable();
            $table->string('kode_institusi_pendidikan', 20)->nullable()->comment('FK to hr_master.mst_institusi_pendidikan.kode');
            $table->string('kode_jurusan_pendidikan', 20)->nullable()->comment('FK to hr_master.mst_jurusan_pendidikan.kode');
            $table->year('tahun_mulai')->nullable();
            $table->year('tahun_selesai')->nullable();
            $table->decimal('ipk', 3, 2)->nullable();

            // E. Compensation & benefits (take home pay per month)
            $table->decimal('gaji_saat_ini', 15, 2)->nullable();
            $table->decimal('gaji_diharapkan', 15, 2)->nullable();

            // F. Others
            $table->boolean('pernah_melamar')->default(false);
            $table->string('keterangan_pernah_melamar', 255)->nullable()->comment('Time and position');
            $table->boolean('punya_usaha_sampingan')->default(false);
            $table->string('keterangan_usaha_sampingan', 255)->nullable();
            $table->boolean('punya_kerabat_di_perusahaan')->default(false);
            $table->string('nama_kerabat', 100)->nullable();
            $table->string('kode_hubungan_kerabat', 10)->nullable()->comment('FK to mst_hubungan.kode');

            // Emergency contact (family), one person
            $table->string('darurat_nama', 100)->nullable();
            $table->string('darurat_kode_hubungan', 10)->nullable()->comment('FK to mst_hubungan.kode');
            $table->string('darurat_no_hp', 20)->nullable();
            $table->string('darurat_alamat', 255)->nullable();

            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            $hrMaster = config('database.connections.hr_master_2026.database');
            $table->foreign('kode_candidate', 'FK_trn_candidate_detail_kode_candidate_to_candidate')
                ->references('kode')->on('trn_candidate')
                ->onUpdate('cascade')->onDelete('cascade');
            $masters = [
                'kewarganegaraan' => 'mst_negara',
                'tempat_lahir' => 'mst_kota',
                'kode_status_pernikahan' => 'mst_status_pernikahan',
                'kode_agama' => 'mst_agama',
                'kode_institusi_pendidikan' => 'mst_institusi_pendidikan',
                'kode_jurusan_pendidikan' => 'mst_jurusan_pendidikan',
            ];
            foreach ($masters as $column => $master) {
                // MySQL caps identifiers at 64 characters, so the master name is left out of the constraint name
                $table->foreign($column, "FK_trn_candidate_detail_{$column}")
                    ->references('kode')->on("{$hrMaster}.{$master}")
                    ->onUpdate('cascade');
            }
            foreach (['kode_hubungan_kerabat', 'darurat_kode_hubungan'] as $column) {
                $table->foreign($column, "FK_trn_candidate_detail_{$column}_to_hubungan")
                    ->references('kode')->on('mst_hubungan')
                    ->onUpdate('cascade');
            }
            foreach (['created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_trn_candidate_detail_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_candidate_detail');
    }
};
