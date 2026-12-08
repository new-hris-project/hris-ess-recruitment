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
        Schema::create('talent_welcome', function (Blueprint $table) {
            $table->string('id', 12)->primary()->comment('TW202401001');
            $table->string('candidate_id', 19)->index('index_welcome_by_candidate_id');
            $table->string('tanggal_masuk', 0)->index('index_welcome_by_tanggal_masuk');
            $table->string('catatan_welcome', 65535)->nullable();
            $table->enum('status', ['Open', 'Accept', 'Reject'])->default('Open');
            $table->boolean('rating')->unsigned()->default(false);
            $table->string('saran_kandidat', 65535)->nullable();
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();
            $table->unsignedInteger('created_by')->nullable()->index('index_welcome_created_by');
            $table->unsignedInteger('updated_by')->nullable()->index('index_welcome_updated_by');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_welcome');
    }
};
