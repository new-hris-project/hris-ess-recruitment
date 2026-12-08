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
        Schema::table('talent_posting', function (Blueprint $table) {
            $table->foreign(['talent_request_id'], 'FK_TP_to_TR_ID')->references(['fcTRNo'])->on('talent_request')->onUpdate('CASCADE');
            $table->foreign(['updated_by'], 'FK_posting_updated_by_to_users')->references(['id'])->on('users')->onUpdate('CASCADE');
            $table->foreign(['created_by'], 'FK_posting_created_by_to_users')->references(['id'])->on('users')->onUpdate('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('talent_posting', function (Blueprint $table) {
            $table->dropForeign('FK_TP_to_TR_ID');
            $table->dropForeign('FK_posting_updated_by_to_users');
            $table->dropForeign('FK_posting_created_by_to_users');
        });
    }
};
