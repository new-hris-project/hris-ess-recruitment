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
        Schema::table('talent_interview_detail', function (Blueprint $table) {
            $table->foreign(['talent_interview_id'], 'FK_interview_detail_to_header')->references(['id'])->on('talent_interview')->onUpdate('CASCADE');
            $table->foreign(['kode_kompetensi'], 'FK_interview_detail_to_kompetensi')->references(['kode_kompetensi'])->on('kompetensi')->onUpdate('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('talent_interview_detail', function (Blueprint $table) {
            $table->dropForeign('FK_interview_detail_to_header');
            $table->dropForeign('FK_interview_detail_to_kompetensi');
        });
    }
};
