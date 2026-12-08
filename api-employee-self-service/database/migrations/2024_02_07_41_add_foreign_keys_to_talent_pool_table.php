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
        Schema::table('talent_pool', function (Blueprint $table) {
            $table->foreign(['created_by'], 'FK_talent_pool_to_users_create')->references(['id'])->on('users')->onUpdate('CASCADE');
            $table->foreign(['candidate_id'], 'FK_talent_pool_to_candidate')->references(['id'])->on('candidate')->onUpdate('CASCADE');
            $table->foreign(['updated_by'], 'FK_talent_pool_to_user_update')->references(['id'])->on('users')->onUpdate('CASCADE');
            $table->foreign(['talent_request_id'], 'FK_talent_pool_to_talent_request')->references(['fcTRNo'])->on('talent_request')->onUpdate('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('talent_pool', function (Blueprint $table) {
            $table->dropForeign('FK_talent_pool_to_users_create');
            $table->dropForeign('FK_talent_pool_to_candidate');
            $table->dropForeign('FK_talent_pool_to_user_update');
            $table->dropForeign('FK_talent_pool_to_talent_request');
        });
    }
};
