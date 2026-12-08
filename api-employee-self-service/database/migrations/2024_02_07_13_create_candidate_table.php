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
        Schema::create('candidate', function (Blueprint $table) {
            $table->string('id', 19)->primary()->comment('CANDIDATE9900000001');
            $table->string('talent_request_id', 12)->index('FK_candidate_to_tr');
            $table->string('talent_pool_id', 14)->nullable()->index('index_candidate_by_tpool_id');
            $table->string('nama', 100)->index('index_candidate_by_nama');
            $table->string('email')->index('index_candidate_by_email');
            $table->string('no_hp', 50)->index('index_candidate_by_no_hp');
            $table->string('cv_path', 250)->index('index_candidate_by_cv_path');
            $table->enum('status', ['Selection', 'Screening', 'Interview', 'Psikotest', 'Offering', 'MCU', 'Welcome'])->default('Screening')->index('index_candidate_by_status');
            $table->boolean('active')->default(true);
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();
            $table->string('last_ip_address', 36)->nullable();
            $table->unsignedInteger('created_by')->nullable()->index('index_candidate_created_by');
            $table->unsignedInteger('updated_by')->nullable()->index('index_candidate_updated_by');

            $table->unique(['email', 'no_hp', 'talent_request_id', 'talent_pool_id'], 'unique_candidate');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('candidate');
    }
};
