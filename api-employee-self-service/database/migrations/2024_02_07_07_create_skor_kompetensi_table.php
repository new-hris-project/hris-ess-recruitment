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
        Schema::create('skor_kompetensi', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kode_kompetensi', 15)->index('index_skor_kompetensi_by_kode');
            $table->string('nama_item', 100)->index('index_skor_kompetensi_by_nama');
            $table->string('uraian', 500)->index('index_skor_kompetensi_by_uraian');
            $table->unsignedInteger('min_score')->index('index_skor_kompetensi_by_min_score');
            $table->unsignedInteger('max_score')->index('index_skor_kompetensi_by_max_score');
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();

            $table->unique(['kode_kompetensi', 'nama_item'], 'unique_skor_kompetensi');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('skor_kompetensi');
    }
};
