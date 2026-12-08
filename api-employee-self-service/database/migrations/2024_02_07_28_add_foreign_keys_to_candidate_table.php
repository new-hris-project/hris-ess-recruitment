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
        Schema::table('candidate', function (Blueprint $table) {
            $table->foreign(['updated_by'], 'FK_candidate_updated_by_to_users')->references(['id'])->on('users')->onUpdate('CASCADE');
            $table->foreign(['created_by'], 'FK_candidate_created_by_to_users')->references(['id'])->on('users')->onUpdate('CASCADE');
            $table->foreign(['talent_request_id'], 'FK_candidate_to_tr')->references(['fcTRNo'])->on('talent_request')->onUpdate('CASCADE');
            $table->foreign(['talent_pool_id'], 'FK_candidate_to_talent_pool')->references(['id'])->on('talent_pool')->onUpdate('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('candidate', function (Blueprint $table) {
            $table->dropForeign('FK_candidate_updated_by_to_users');
            $table->dropForeign('FK_candidate_created_by_to_users');
            $table->dropForeign('FK_candidate_to_tr');
            $table->dropForeign('FK_candidate_to_talent_pool');
        });
    }
};
