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
        Schema::create('talent_offering', function (Blueprint $table) {
            $table->string('id', 12)->primary()->comment('TA202401001');
            $table->string('candidate_id', 19)->index('index_offering_by_candidate');
            $table->enum('status', ['Open', 'Accept', 'Reject'])->default('Open');
            $table->string('catatan_offering', 65535)->nullable();
            $table->boolean('active')->unsigned()->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();
            $table->unsignedInteger('created_by')->nullable()->index('index_offering_created_by');
            $table->unsignedInteger('updated_by')->nullable()->index('index_offering_updated_by');

            $table->unique(['candidate_id'], 'unique_offering');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_offering');
    }
};
