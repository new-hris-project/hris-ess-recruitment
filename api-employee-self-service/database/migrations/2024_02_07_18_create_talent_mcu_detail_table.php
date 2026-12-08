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
        Schema::create('talent_mcu_detail', function (Blueprint $table) {
            $table->increments('id');
            $table->string('talent_mcu_id', 13)->index('index_muc_detail_header_id');
            $table->string('dokumen_susulan', 500);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_mcu_detail');
    }
};
