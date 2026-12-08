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
        Schema::create('talent_posting', function (Blueprint $table) {
            $table->string('id', 11)->primary()->comment('TP202401001');
            $table->string('talent_request_id', 19)->index('index_tp_by_tr_id');
            $table->enum('media_platform', ['Linkedin', 'Jobstreet', 'Internal'])->index('index_by_media_platform');
            $table->string('link_media_platform', 65535)->nullable();
            $table->string('tanggal_berlaku', 0)->index('index_by_tanggal_berlaku');
            $table->string('dokumen_pendukung', 250)->nullable();
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();
            $table->unsignedInteger('created_by')->nullable()->index('index_posting_created_by');
            $table->unsignedInteger('updated_by')->nullable()->index('index_posting_updated_by');

            $table->index(['tanggal_berlaku'], 'index_by_dokumen_pendukung');
            $table->unique(['talent_request_id', 'media_platform'], 'unique_tp');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_posting');
    }
};
