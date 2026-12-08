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
        Schema::create('talent_welcome_detail', function (Blueprint $table) {
            $table->increments('id');
            $table->string('talent_welcome_id', 12);
            $table->string('kode_item_checklist', 14)->index('index_welcome_detail_by_kode_welcome_list')->comment('reff to master welcome list WELCOMELIST001');
            $table->boolean('status')->unsigned()->index('index_welcome_detail_by_status');
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();

            $table->unique(['talent_welcome_id', 'kode_item_checklist'], 'unique_talent_welcome_detail');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_welcome_detail');
    }
};
