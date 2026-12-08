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
        Schema::create('list_welcome', function (Blueprint $table) {
            $table->string('kode_list', 14)->primary()->comment('WELCOMELIST001');
            $table->string('nama_list', 100)->index('index_welcome_list_by_nama');
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();

            $table->index(['kode_list'], 'index_welcome_list_by_kode');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('list_welcome');
    }
};
