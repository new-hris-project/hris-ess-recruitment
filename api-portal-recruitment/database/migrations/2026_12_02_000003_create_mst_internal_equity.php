<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UAT 2026-12-02: Internal Equity, the salary ranges payroll compares a C&B proposal with (shown on the C&B proposal and the C&B
 * approval). One global set, uploaded from an Excel template by payroll: each upload replaces every row. A row is one group (e.g.
 * "Gol F1-F3 Pekanbaru Office") and one figure (Min, Max, Median, 75%) with GP (gaji pokok) and TP (tunjangan prestasi), as uploaded;
 * GP + TP is worked out by the API, never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mst_internal_equity', function (Blueprint $table) {
            $table->id();
            $table->string('kelompok', 150)->comment('The group, as uploaded, e.g. Gol F1-F3 Pekanbaru Office');
            $table->string('keterangan', 30)->comment('The figure: Min, Max, Median, 75%');
            $table->unsignedInteger('urutan')->comment('Row order of the upload');
            $table->decimal('gp', 15, 2)->nullable()->comment('Gaji pokok');
            $table->decimal('tp', 15, 2)->nullable()->comment('Tunjangan prestasi');
            $table->dateTime('created_at')->nullable()->comment('When the upload was made');
            $table->string('created_by', 10)->nullable()->comment('Who uploaded it');

            $table->index('urutan', 'idx_mst_internal_equity_urutan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mst_internal_equity');
    }
};
