<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The technical test is only its final result now (the user's call, 2026-10-28): HR uploads the result files of a candidate,
 * then passes or fails the step on the step row (like screening). No test is assigned. Files live in api-hris's storage,
 * technical_test/{kode_candidate}/ (disk technical_test_result).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_technical_test_result', function (Blueprint $table) {
            $table->id();
            $table->string('kode_candidate', 20)->index();
            $table->string('nama_file', 255);
            $table->string('path', 500);
            $table->unsignedBigInteger('ukuran')->nullable();
            $table->string('mime', 100)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_technical_test_result');
    }
};
