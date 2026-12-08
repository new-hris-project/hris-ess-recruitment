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
        Schema::create('kompetensi', function (Blueprint $table) {
            $table->string('kode_kompetensi', 15)->primary();
            $table->string('nama_kompetensi', 50)->index('index_kompetensi_by_nama');
            $table->string('keterangan', 250);
            $table->enum('group_kompetensi', ['Tidak Dibatasi', 'CFIT', 'PAPI', 'VALUES'])->default('Tidak Dibatasi')->index('index_kompetensi_by_keterangan');
            $table->enum('jenis_test', ['Tidak dibatasi', 'Interview', 'Psikotest'])->default('Tidak dibatasi');
            $table->unsignedTinyInteger('urutan')->default(1);
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();

            $table->index(['kode_kompetensi'], 'index_kompetensi_by_kode');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('kompetensi');
    }
};
