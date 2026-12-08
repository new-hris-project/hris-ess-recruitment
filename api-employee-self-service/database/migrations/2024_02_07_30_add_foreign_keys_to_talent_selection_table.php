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
        Schema::table('talent_selection', function (Blueprint $table) {
            $table->foreign(['talent_request_id'], 'FK_TS_to_TR')->references(['fcTRNo'])->on('talent_request')->onUpdate('CASCADE');
            $table->foreign(['updated_by'], 'FK_selection_updated_by_to_users')->references(['id'])->on('users')->onUpdate('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('talent_selection', function (Blueprint $table) {
            $table->dropForeign('FK_TS_to_TR');
            $table->dropForeign('FK_selection_updated_by_to_users');
        });
    }
};
