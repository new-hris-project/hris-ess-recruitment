<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per released or blacklisted candidate, per talent request. Duplicate emails are accepted.
 * Blacklisted means blacklisted_at IS NOT NULL. The blacklist follows the email (the only way to recognise the same
 * person): the application layer blacklists / un-blacklists every row with that email, and inserts a new row
 * already blacklisted when its email is. kode_alasan is the reason picked from mst_alasan (no free text).
 * nama_jabatan_ptk / nama_organisasi_ptk stay because manual-input rows have no talent request to read them from.
 * talent_request_id has no FK yet (trn_talent_request does not exist in this database).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_talent_pool', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Released and blacklisted candidates');

            $table->string('id', 14)->primary();
            $table->string('nama_jabatan_ptk', 100);
            $table->string('nama_organisasi_ptk', 100);
            $table->string('talent_request_id', 13)->nullable()->index('index_trn_talent_pool_by_talent_request_id')->comment('trn_talent_request.kode (FK to be added later)');
            $table->string('nama', 200);
            $table->string('email', 100)->index('index_trn_talent_pool_by_email')->comment('Stored lowercased; used to recognise a blacklisted person');
            $table->string('no_hp', 20)->nullable();
            $table->boolean('is_manual_input')->default(false);
            $table->boolean('active')->default(true);
            $table->string('kode_alasan', 10)->nullable()->comment('Why the candidate was released or blacklisted, FK to mst_alasan.kode; required by the app, nullable for manual input');
            $table->dateTime('blacklisted_at')->nullable()->comment('NULL = not blacklisted');
            $table->string('blacklisted_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            $hrMaster = config('database.connections.hr_master_2026.database');
            $table->foreign('kode_alasan', 'FK_trn_talent_pool_kode_alasan_to_alasan')
                ->references('kode')->on('mst_alasan')
                ->onUpdate('cascade');
            foreach (['blacklisted_by', 'created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_trn_talent_pool_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_talent_pool');
    }
};
