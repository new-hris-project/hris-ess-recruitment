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
        Schema::create('talent_selection', function (Blueprint $table) {
            $table->string('id', 12)->primary()->comment('TS9900000001');
            $table->string('talent_request_id', 12)->index('idx_ts_by_talent_request_id')->comment('PTK202401001');
            $table->string('nama', 100);
            $table->string('email');
            $table->string('no_hp', 50);
            $table->string('cv_path', 250);
            $table->enum('status', ['Open', 'Accept', 'Reject', 'Pool'])->default('Open');
            $table->boolean('active')->default(true);
            $table->string('last_ip_address', 36)->nullable();
            $table->unsignedInteger('updated_by')->nullable()->index('index_selection_updated_by');
            $table->string('created_at', 0)->nullable();
            $table->string('updated_at', 0)->nullable();

            $table->unique(['talent_request_id', 'email', 'no_hp'], 'unique_ts');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('talent_selection');
    }
};
