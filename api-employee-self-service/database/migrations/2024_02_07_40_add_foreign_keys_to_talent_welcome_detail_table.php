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
        Schema::table('talent_welcome_detail', function (Blueprint $table) {
            $table->foreign(['talent_welcome_id'], 'FK_welcome_detail_to_header')->references(['id'])->on('talent_welcome')->onUpdate('CASCADE');
            $table->foreign(['kode_item_checklist'], 'FK_welcome_detail_to_list_welcome')->references(['kode_list'])->on('list_welcome')->onUpdate('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('talent_welcome_detail', function (Blueprint $table) {
            $table->dropForeign('FK_welcome_detail_to_header');
            $table->dropForeign('FK_welcome_detail_to_list_welcome');
        });
    }
};
