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
        Schema::table('talent_mcu_detail', function (Blueprint $table) {
            $table->foreign(['talent_mcu_id'], 'FK_mcu_detail_to_header')->references(['id'])->on('talent_mcu')->onUpdate('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('talent_mcu_detail', function (Blueprint $table) {
            $table->dropForeign('FK_mcu_detail_to_header');
        });
    }
};
