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
        Schema::table('talent_psikotest', function (Blueprint $table) {
            $table->foreign(['created_by'], 'FK_psikotest_created_by_to_users')->references(['id'])->on('users')->onUpdate('CASCADE');
            $table->foreign(['updated_by'], 'FK_psikotest_updated_by_to_users')->references(['id'])->on('users')->onUpdate('CASCADE');
            $table->foreign(['candidate_id'], 'FK_psikotest_to_candidate')->references(['id'])->on('candidate')->onUpdate('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('talent_psikotest', function (Blueprint $table) {
            $table->dropForeign('FK_psikotest_created_by_to_users');
            $table->dropForeign('FK_psikotest_updated_by_to_users');
            $table->dropForeign('FK_psikotest_to_candidate');
        });
    }
};
