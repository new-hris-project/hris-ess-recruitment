<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Changes made to a PTK after it was filed: one row per field changed, written in the same transaction as the change
 * (PATCH /talent-requests/{kode}/flags for now). Append-only. PTKs changed before this table have no history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trn_talent_request_history', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Changes made to a PTK after it was filed: which field, from what to what, by whom, when');

            $table->id();
            $table->string('kode_talent_request', 13)->comment('FK to trn_talent_request.kode');
            $table->string('kolom', 40)->comment('The column changed, e.g. is_diiklankan');
            $table->string('dari', 255)->nullable()->comment('Value before');
            $table->string('ke', 255)->nullable()->comment('Value after');
            $table->string('nik', 10)->nullable()->comment('NIK of the HR user (no FK: a NIK missing from mst_biodata must never block a change)');
            $table->dateTime('created_at');

            $table->index(['kode_talent_request', 'created_at'], 'index_trn_talent_request_history_by_ptk');

            $table->foreign('kode_talent_request', 'FK_trn_talent_request_history_to_talent_request')
                ->references('kode')->on('trn_talent_request')
                ->onUpdate('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_talent_request_history');
    }
};
