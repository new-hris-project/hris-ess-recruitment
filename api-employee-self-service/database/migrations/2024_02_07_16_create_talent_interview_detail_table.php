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
        Schema::create('talent_interview_detail', function (Blueprint $table) {
            $table->increments('id');
            $table->string('talent_interview_id', 12)->index('index_interview_detail_to_header');
            $table->enum('pemberi_nilai', ['Tidak Dibatasi', 'Recruitment', 'User'])->default('Tidak Dibatasi');
            $table->string('kode_kompetensi', 15)->index('index_interview_kompetensi');
            $table->unsignedInteger('nilai');
            $table->string('keterangan', 65535)->nullable();
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();

            $table->unique(['talent_interview_id', 'pemberi_nilai', 'kode_kompetensi'], 'unique_detail_interview');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_interview_detail');
    }
};
