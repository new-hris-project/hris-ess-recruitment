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
        Schema::create('talent_mcu', function (Blueprint $table) {
            $table->string('id', 13)->primary()->comment('MCU202401001');
            $table->string('candidate_id', 19)->index('index_mcu_candidate');
            $table->enum('status', ['Open', 'Accept', 'Reject'])->default('Open');
            $table->string('tanggal_mcu', 0)->index('index_mcu_tanggal_mcu');
            $table->string('id_lab_kerjasama', 6)->index('index_mcu_lab_kerjasama');
            $table->integer('biaya_mcu');
            $table->string('dokumen_mcu', 250);
            $table->string('catatan_mcu', 65535);
            $table->string('dokumen_mcu_susulan', 250)->nullable();
            $table->string('catatan_mcu_susulan', 65535)->nullable();
            $table->boolean('active');
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();
            $table->unsignedInteger('created_by')->nullable()->index('index_mcu_created_by');
            $table->unsignedInteger('updated_by')->nullable()->index('index_mcu_updated_by');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_mcu');
    }
};
