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
        Schema::create('talent_interview', function (Blueprint $table) {
            $table->string('id', 12)->primary();
            $table->string('candidate_id', 19)->index('index_interview_to_candidate');
            $table->string('tanggal_interview', 0);
            $table->enum('status', ['Open', 'Accept', 'Reject'])->default('Open');
            $table->string('file_interview_user', 250);
            $table->string('file_interview_recruitment', 250);
            $table->string('catatan_user', 65535)->nullable();
            $table->string('catatan_recruitment', 65535)->nullable();
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();
            $table->unsignedInteger('created_by')->nullable()->index('index_interview_created_by');
            $table->unsignedInteger('updated_by')->nullable()->index('index_interview_updated_by');

            $table->unique(['candidate_id'], 'unique_interview');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_interview');
    }
};
