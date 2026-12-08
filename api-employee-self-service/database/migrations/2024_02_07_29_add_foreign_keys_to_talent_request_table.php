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
        Schema::table('talent_request', function (Blueprint $table) {
            $table->foreign(['fcDepartemen'], 'FK_TR_to_organisasi')->references(['kode_organisasi'])->on('mst_organisasi')->onUpdate('CASCADE');
            $table->foreign(['created_by'], 'FK_request_created_by_to_users')->references(['id'])->on('users')->onUpdate('CASCADE');
            $table->foreign(['fcLapor'], 'FK_TR_to_biodata')->references(['nik'])->on('mst_biodata')->onUpdate('CASCADE');
            $table->foreign(['fcLokasi'], 'FK_TR_to_lokasi')->references(['kode_lokasi'])->on('mst_lokasi')->onUpdate('CASCADE');
            $table->foreign(['fcGolongan'], 'FK_TR_to_tingkat_jabatan')->references(['kode_tingkat_jabatan'])->on('mst_tingkat_jabatan')->onUpdate('CASCADE');
            $table->foreign(['updated_by'], 'FK_request_updated_by_to_users')->references(['id'])->on('users')->onUpdate('CASCADE');
            $table->foreign(['fcJabatan'], 'FK_TR_to_jabatan')->references(['kode_jabatan'])->on('mst_jabatan')->onUpdate('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('talent_request', function (Blueprint $table) {
            $table->dropForeign('FK_TR_to_organisasi');
            $table->dropForeign('FK_request_created_by_to_users');
            $table->dropForeign('FK_TR_to_biodata');
            $table->dropForeign('FK_TR_to_lokasi');
            $table->dropForeign('FK_TR_to_tingkat_jabatan');
            $table->dropForeign('FK_request_updated_by_to_users');
            $table->dropForeign('FK_TR_to_jabatan');
        });
    }
};
