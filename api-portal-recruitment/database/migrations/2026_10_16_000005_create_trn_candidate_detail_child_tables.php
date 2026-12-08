<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Repeating groups of the candidate details: family, training, job experience, references. */
return new class extends Migration
{
    /** Table name => closure adding the columns specific to it. */
    private function definitions(): array
    {
        return [
            'trn_candidate_family' => function (Blueprint $table) {
                $table->string('nama', 100);
                $table->string('kode_hubungan', 10)->comment('FK to mst_hubungan.kode');
                $table->date('tanggal_lahir')->nullable();
                $table->string('pekerjaan', 100)->nullable();
            },
            'trn_candidate_training' => function (Blueprint $table) {
                $table->string('subjek', 150);
                $table->string('penyelenggara', 150)->nullable();
                $table->string('durasi', 50)->nullable();
                $table->string('periode', 50)->nullable();
            },
            'trn_candidate_job_experience' => function (Blueprint $table) {
                $table->string('nama_perusahaan', 150);
                $table->string('periode', 50)->nullable();
                $table->string('lokasi_kerja', 150)->nullable();
                $table->string('posisi_terakhir', 100)->nullable();
                $table->string('posisi_dalam_struktur', 150)->nullable()->comment('Position in the organization structure');
                $table->text('tanggung_jawab')->nullable();
                $table->string('alasan_keluar', 255)->nullable();
            },
            'trn_candidate_reference' => function (Blueprint $table) {
                $table->string('nama', 100);
                $table->string('kode_hubungan', 10)->nullable()->comment('FK to mst_hubungan.kode');
                $table->string('no_hp', 20)->nullable();
                $table->string('perusahaan', 150)->nullable();
            },
        ];
    }

    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        foreach ($this->definitions() as $name => $columns) {
            Schema::create($name, function (Blueprint $table) use ($name, $columns, $hrMaster) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_general_ci';

                $table->id();
                $table->string('kode_candidate', 14)->index("index_{$name}_by_kode_candidate")->comment('FK to trn_candidate.kode');
                $columns($table);
                $table->dateTime('created_at')->nullable();
                $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
                $table->dateTime('updated_at')->nullable();
                $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

                $table->foreign('kode_candidate', "FK_{$name}_kode_candidate_to_candidate")
                    ->references('kode')->on('trn_candidate')
                    ->onUpdate('cascade')->onDelete('cascade');
                if (in_array($name, ['trn_candidate_family', 'trn_candidate_reference'], true)) {
                    $table->foreign('kode_hubungan', "FK_{$name}_kode_hubungan_to_hubungan")
                        ->references('kode')->on('mst_hubungan')
                        ->onUpdate('cascade');
                }
                foreach (['created_by', 'updated_by'] as $column) {
                    $table->foreign($column, "FK_{$name}_{$column}_to_biodata")
                        ->references('nik')->on("{$hrMaster}.mst_biodata")
                        ->onUpdate('cascade');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys($this->definitions())) as $name) {
            Schema::dropIfExists($name);
        }
    }
};
