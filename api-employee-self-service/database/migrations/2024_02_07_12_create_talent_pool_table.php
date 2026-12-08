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
        Schema::create('talent_pool', function (Blueprint $table) {
            $table->string('id', 14)->primary()->comment('TPOOL202402001');
            $table->string('candidate_id', 19)->index('index_talent_pool_by_candidate_id')->comment('reff to candidate ID');
            $table->string('nama_jabatan_ptk', 100);
            $table->string('nama_organisasi_ptk', 100);
            $table->string('talent_request_id', 12)->nullable()->index('index_talent_pool_by_talent_request_id')->comment('PTK yang di pilih');
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->unsignedInteger('created_by')->nullable()->index('index_talent_pool_by_created_by');
            $table->unsignedInteger('updated_by')->nullable()->index('index_talent_pool_by_updated_by');
            $table->string('last_ip_address', 36)->nullable();

            $table->unique(['candidate_id'], 'unique_talent_pool');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_pool');
    }
};
