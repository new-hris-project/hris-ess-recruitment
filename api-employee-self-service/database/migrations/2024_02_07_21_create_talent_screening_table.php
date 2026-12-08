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
        Schema::create('talent_screening', function (Blueprint $table) {
            $table->string('id', 17)->primary()->comment('TSCREEN202401001');
            $table->string('candidate_id', 19)->index('index_screening_by_candidate_id');
            $table->enum('status', ['Open', 'Accept', 'Reject', 'Pool'])->default('Open');
            $table->string('catatan', 65535)->nullable();
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();
            $table->unsignedInteger('created_by')->nullable()->index('index_screening_created_by');
            $table->unsignedInteger('updated_by')->nullable()->index('index_screening_updated_by');

            $table->unique(['candidate_id'], 'unique_screening');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_screening');
    }
};
