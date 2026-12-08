<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('talent_request', function (Blueprint $table) {
            $table->string('fcTRNo', 12)->primary();
            $table->string('fcDepartemen', 15)->index('index_TR_by_fcDepartemen');
            $table->string('fcJabatan', 8)->index('index_TR_by_fcJabatan');
            $table->string('fcLapor', 10)->index('index_TR_by_fcLapor');
            $table->string('fcLaporJabatan', 100)->index('index_TR_by_fcLaporJabatan');
            $table->string('fcRingkasanPosisi', 65535)->index('index_TR_by_fcRingkasanPosisi');
            $table->string('fcTugasUtama', 65535)->index('index_TR_by_fcTugasUtama');
            $table->enum('fcStaff', ['Staff', 'Non Staff'])->index('index_TR_by_fcStaff');
            $table->enum('fcStatusKaryawan', ['Karyawan Tetap', 'Karyawan Kontrak'])->index('index_TR_by_fcStatusKaryawan');
            $table->string('fcGolongan', 4)->nullable()->index('index_TR_by_fcGolongan');
            $table->string('fcLokasi', 5)->index('index_TR_by_fcLokasi');
            $table->enum('fcKategori', ['Harus', 'Butuh', 'Bagus Jika Ada'])->nullable()->index('index_TR_by_fcKategori');
            $table->enum('fcPosisiBaru', ['Posisi Baru', 'Penggantian'])->index('index_TR_by_fcPosisiBaru');
            $table->string('fcAlasanBaru', 65535)->nullable()->index('index_TR_by_fcAlasanBaru');
            $table->unsignedInteger('fcQuantity')->default(1)->index('index_TR_by_fcQuantity')->comment('pencatatan jumlah kebutuhan TK default 1');
            $table->enum('fcJenisKelamin', ['Tidak Dibatasi', 'Pria', 'Wanita'])->index('index_TR_by_fcJenisKelamin');
            $table->enum('fcStatusPernikahan', ['Tidak Dibatasi', 'Menikah', 'Lajang'])->index('index_TR_by_fcStatusPernikahan');
            $table->unsignedInteger('fnUsiaMin')->index('index_TR_by_fnUsiaMin');
            $table->unsignedInteger('fnUsiaMax')->index('index_TR_by_fnUsiaMax');
            $table->enum('fcPendidikan', ['Tidak Dibatasi', 'SD', 'SMP', 'SMU', 'Diploma 1/2/3', 'S1', 'S2', 'S3'])->index('index_TR_by_fcPendidikan');
            $table->string('fcKeterampilan', 65535)->nullable()->index('index_TR_by_fcKeterampilan');
            $table->unsignedInteger('fcPengalaman')->index('index_TR_by_fcPengalaman');
            $table->string('fcSeleksiKualifikasi', 65535)->nullable();
            $table->enum('fcAnggaran', ['Tersedia/Dibudgetkan', 'Tidak Tersedia/Tidak Dibudgetkan'])->nullable()->index('index_TR_by_fcAnggaran');
            $table->enum('fcJenisRuangan', ['Cubical', 'Ruangan', 'Lapangan'])->nullable()->index('index_TR_by_fcJenisRuangan');
            $table->string('fcNoRuangan', 15)->nullable();
            $table->string('fcNamaPembuat', 100)->index('index_TR_by_fcNamaPembuat');
            $table->enum('fcStatus', ['Open', 'Cancel', 'Done'])->default('Open')->index('index_TR_by_fcStatus');
            $table->string('fcKeteranganUbahStatus', 65535)->nullable();
            $table->string('fdTanggalDibuat', 0)->index('index_TR_by_fdTanggalDibuat');
            $table->string('fcNamaPenyetuju', 100)->nullable();
            $table->string('fdTanggalDisetujui', 0)->nullable();
            $table->string('fcNamaPengetahui', 100)->nullable();
            $table->string('fdTanggalDiketahui', 0)->nullable();
            $table->string('fcNamaPenyetujuHR', 100)->nullable();
            $table->string('fdTanggalDiketahuiHR', 0)->nullable();
            $table->string('fcFileUploaded', 250)->index('index_TR_by_fcFileUploaded');
            $table->boolean('fcActive')->default(true);
            $table->string('fcCreatedBy', 10)->nullable()->index('index_TR_by_fcCreatedBy');
            $table->string('fdCreated', 0)->nullable()->index('index_TR_by_fdCreated');
            $table->string('fcIPCreate', 36)->nullable();
            $table->string('fcUpdatedBy', 10)->nullable()->index('index_TR_by_fcUpdatedBy');
            $table->string('fdUpdated', 0)->nullable()->index('index_TR_by_fdUpdated');
            $table->string('fcIPUpdate', 36)->nullable();
            $table->unsignedInteger('created_by')->nullable()->index('index_request_created_by');
            $table->unsignedInteger('updated_by')->nullable()->index('index_request_updated_by');

            $table->index(['fcTRNo'], 'index_TR_by_fcTRNo');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_request');
    }
};
