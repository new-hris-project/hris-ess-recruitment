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
        Schema::create('lab_kerjasama', function (Blueprint $table) {
            $table->string('id', 6)->primary()->comment('LAB001');
            $table->string('nama_lab', 100);
            $table->string('alamat_lab', 65535);
            $table->string('telp_lab', 50)->nullable();
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('lab_kerjasama');
    }
};
