<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Small lookup tables owned by this project (hr_master_2026 belongs to another system, so they live here).
 * - mst_alasan: reasons picked from a dropdown when a candidate is released or blacklisted (no free text).
 * - mst_hubungan: relationship to the candidate (Ayah, Ibu, Suami, ...) for family, references, emergency contact
 *   and relatives in the company.
 * Rows are seeded separately; deactivate with aktif = 0 instead of deleting.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        foreach (['mst_alasan' => 'Reasons for releasing or blacklisting a candidate', 'mst_hubungan' => 'Relationship types'] as $name => $comment) {
            Schema::create($name, function (Blueprint $table) use ($name, $comment, $hrMaster) {
                $table->engine = 'InnoDB';
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_general_ci';
                $table->comment($comment);

                $table->string('kode', 10)->primary();
                $table->string('nama', 100);
                $table->boolean('aktif')->default(true);
                $table->dateTime('created_at')->nullable();
                $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
                $table->dateTime('updated_at')->nullable();
                $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

                foreach (['created_by', 'updated_by'] as $column) {
                    $table->foreign($column, "FK_{$name}_{$column}_to_biodata")
                        ->references('nik')->on("{$hrMaster}.mst_biodata")
                        ->onUpdate('cascade');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mst_hubungan');
        Schema::dropIfExists('mst_alasan');
    }
};
