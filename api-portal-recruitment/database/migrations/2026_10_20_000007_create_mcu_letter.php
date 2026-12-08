<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The MCU letter (surat MCU) the candidate takes to the clinic.
 * - trn_mcu: the number (MCU/<year>/<running number>, made once, unique), the issue date and how many times the letter was
 *   issued again after the first (revisi_surat). Everything else in the letter is read from current data.
 * - mst_surat_perusahaan: what the letter needs about the company the candidate is placed in and that no other table keeps:
 *   address, contact number, the header lines and the name of the recruitment manager. Filled in by HR, one row per company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_mcu', function (Blueprint $table) {
            $table->string('nomor_surat', 30)->nullable()->unique('unique_trn_mcu_nomor_surat')->after('report_url')->comment('MCU/<year>/<4 digits>, empty until the letter is issued');
            $table->date('tanggal_surat')->nullable()->after('nomor_surat')->comment('Date of the latest issue of the letter');
            $table->unsignedSmallInteger('revisi_surat')->default(0)->after('tanggal_surat')->comment('How many times the letter was issued again');
        });

        Schema::create('mst_surat_perusahaan', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Company details for letters (MCU letter): address, contact, header, recruitment manager');

            $table->string('kode_perusahaan', 15)->primary()->comment('FK to hr_master.mst_perusahaan.kode');
            $table->text('alamat')->nullable();
            $table->string('no_kontak', 50)->nullable();
            $table->string('nama_recruitment_manager', 100)->nullable();
            $table->text('kop')->nullable()->comment('Header lines of the letter, free text');
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            $hrMaster = config('database.connections.hr_master_2026.database');
            $table->foreign('kode_perusahaan', 'FK_mst_surat_perusahaan_kode_perusahaan_to_perusahaan')
                ->references('kode')->on("{$hrMaster}.mst_perusahaan")
                ->onUpdate('cascade');
            foreach (['created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_mst_surat_perusahaan_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mst_surat_perusahaan');

        Schema::table('trn_mcu', function (Blueprint $table) {
            $table->dropUnique('unique_trn_mcu_nomor_surat');
            $table->dropColumn(['nomor_surat', 'tanggal_surat', 'revisi_surat']);
        });
    }
};
