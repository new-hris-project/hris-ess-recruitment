<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The PTK form fields (Form Permohonan Tenaga Kerja, sheet "New (2)", sections A, B and C, filled by the hiring manager)
 * on trn_talent_request, plus the languages it asks for in trn_talent_request_bahasa.
 * See docs/superpowers/specs/2026-10-20-ptk-form-fields-design.md.
 *
 * Not stored because they already exist: location, position, department, grade and superior (from the org-structure
 * slot), request date (created_at), needed date, the new-position explanation (alasan_permohonan).
 * Every new column is nullable (is_rahasia / is_diiklankan have defaults) so the PTKs filed before stay valid; the
 * required fields (*) of the form are enforced by the form, not by the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::table('trn_talent_request', function (Blueprint $table) use ($hrMaster) {
            // A. Request details
            $table->string('kode_tipe_karyawan', 5)->nullable()->after('jumlah_kebutuhan')
                ->comment('Kind of hire, FK to hr_master.mst_tipe_karyawan.kode (PMN, CON, TRN, MHS)');
            $table->unsignedSmallInteger('durasi_bulan')->nullable()->after('kode_tipe_karyawan')
                ->comment('Contract / internship length in months; pre-filled from mst_tipe_karyawan.bulan, editable; empty = no end');
            $table->string('alasan_kebutuhan', 20)->nullable()->after('durasi_bulan')->comment('penggantian | posisi_baru');
            $table->string('nik_digantikan', 10)->nullable()->after('alasan_kebutuhan')
                ->comment('Replacement: the holder being replaced, FK to hr_master.mst_biodata.nik');
            $table->string('keterangan_penggantian', 20)->nullable()->after('nik_digantikan')
                ->comment('Replacement: resign | promosi | mutasi | terminasi | pensiun');
            $table->date('tanggal_terakhir_bekerja')->nullable()->after('keterangan_penggantian')->comment('Replacement: last working day of the holder');
            $table->boolean('is_dianggarkan')->nullable()->after('tanggal_terakhir_bekerja')->comment('The position is in the budget');
            $table->boolean('is_rahasia')->default(false)->after('is_dianggarkan')->comment('Confidential: never shown on the career site');
            $table->boolean('is_diiklankan')->default(true)->after('is_rahasia')->comment('May be advertised openly (career site); older PTKs count as yes');
            // B. Scope of work
            $table->text('deskripsi_pekerjaan')->nullable()->after('is_diiklankan')->comment('Tasks and responsibilities (full job description for a new position)');
            // C. Competencies (languages: trn_talent_request_bahasa)
            $table->text('kompetensi_wajib')->nullable()->after('deskripsi_pekerjaan')->comment('Must have');
            $table->text('kompetensi_tambahan')->nullable()->after('kompetensi_wajib')->comment('Nice to have');
            $table->string('pendidikan_minimum', 10)->nullable()->after('kompetensi_tambahan')
                ->comment('SMA/SMK | D1/D2/D3 | D4/S1 | S2/S3 (hr_master has no education-level master)');
            $table->string('jurusan', 255)->nullable()->after('pendidikan_minimum');
            $table->unsignedDecimal('pengalaman_minimum_tahun', 4, 1)->nullable()->after('jurusan')->comment('Years of work experience');
            $table->string('status_pernikahan', 20)->nullable()->after('pengalaman_minimum_tahun')->comment('menikah | lajang | tidak_ditentukan');
            $table->unsignedTinyInteger('usia_min')->nullable()->after('status_pernikahan');
            $table->unsignedTinyInteger('usia_maks')->nullable()->after('usia_min');
            $table->text('preferensi_industri')->nullable()->after('usia_maks')->comment('Sourcing preference: industries');
            $table->text('preferensi_wilayah')->nullable()->after('preferensi_industri')->comment('Sourcing preference: regions / locations');
            $table->text('preferensi_perusahaan_universitas')->nullable()->after('preferensi_wilayah')->comment('Sourcing preference: companies / universities');
            $table->text('informasi_lain')->nullable()->after('preferensi_perusahaan_universitas');

            $table->foreign('kode_tipe_karyawan', 'FK_trn_talent_request_to_tipe_karyawan')
                ->references('kode')->on("{$hrMaster}.mst_tipe_karyawan")
                ->onUpdate('cascade');
            $table->foreign('nik_digantikan', 'FK_trn_talent_request_nik_digantikan_to_biodata')
                ->references('nik')->on("{$hrMaster}.mst_biodata")
                ->onUpdate('cascade');
        });
        DB::statement('ALTER TABLE trn_talent_request ADD CONSTRAINT chk_trn_talent_request_usia CHECK (usia_min IS NULL OR usia_maks IS NULL OR usia_min <= usia_maks)');

        Schema::create('trn_talent_request_bahasa', function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Languages a PTK asks for, with the written and spoken level');

            $table->id();
            $table->string('kode_talent_request', 13)->comment('FK to trn_talent_request.kode');
            $table->string('bahasa', 30)->comment('English, Mandarin, Indonesia, ...');
            $table->string('level_tertulis', 20)->nullable()->comment('Written level; the scale is not decided yet');
            $table->string('level_lisan', 20)->nullable()->comment('Spoken level; the scale is not decided yet');
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            $table->unique(['kode_talent_request', 'bahasa'], 'unique_trn_talent_request_bahasa');
            $table->foreign('kode_talent_request', 'FK_trn_talent_request_bahasa_to_talent_request')
                ->references('kode')->on('trn_talent_request')
                ->onUpdate('cascade');
            foreach (['created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_trn_talent_request_bahasa_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_talent_request_bahasa');

        DB::statement('ALTER TABLE trn_talent_request DROP CONSTRAINT chk_trn_talent_request_usia');
        Schema::table('trn_talent_request', function (Blueprint $table) {
            $table->dropForeign('FK_trn_talent_request_to_tipe_karyawan');
            $table->dropForeign('FK_trn_talent_request_nik_digantikan_to_biodata');
            $table->dropColumn([
                'kode_tipe_karyawan', 'durasi_bulan', 'alasan_kebutuhan', 'nik_digantikan', 'keterangan_penggantian',
                'tanggal_terakhir_bekerja', 'is_dianggarkan', 'is_rahasia', 'is_diiklankan', 'deskripsi_pekerjaan',
                'kompetensi_wajib', 'kompetensi_tambahan', 'pendidikan_minimum', 'jurusan', 'pengalaman_minimum_tahun',
                'status_pernikahan', 'usia_min', 'usia_maks', 'preferensi_industri', 'preferensi_wilayah',
                'preferensi_perusahaan_universitas', 'informasi_lain',
            ]);
        });
    }
};
