<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - mst_interview_template: the interview criteria of an org-structure slot (the position a PTK asks for), or the
 *   default template (no slot) used when a slot has none. One template per slot; only one default (enforced in the
 *   application).
 * - mst_interview_template_kriteria: the template's criteria in order. Deleting a criterion drops it from templates.
 * When an interviewer is added to a session, their score rows are pre-filled from the template.
 */
return new class extends Migration
{
    private function audit(Blueprint $table, string $name, string $hrMaster): void
    {
        $table->dateTime('created_at')->nullable();
        $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        $table->dateTime('updated_at')->nullable();
        $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
        foreach (['created_by', 'updated_by'] as $column) {
            $table->foreign($column, "FK_{$name}_{$column}_to_biodata")
                ->references('nik')->on("{$hrMaster}.mst_biodata")
                ->onUpdate('cascade');
        }
    }

    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::create('mst_interview_template', function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Interview criteria template of an org-structure slot, or the default template');

            $table->id();
            $table->unsignedBigInteger('id_struktur_organisasi_detail')->nullable()
                ->unique('unique_mst_interview_template_by_slot')
                ->comment('FK to hr_master.mst_struktur_organisasi_detail.id; NULL on the default template');
            $table->string('nama', 150)->comment('Defaults to the slot alias, else the position name');
            $table->boolean('is_default')->default(false)->comment('Used when the slot has no template; only one');
            $this->audit($table, 'mst_interview_template', $hrMaster);

            $table->foreign('id_struktur_organisasi_detail', 'FK_mst_interview_template_to_so_detail')
                ->references('id')->on("{$hrMaster}.mst_struktur_organisasi_detail");
        });

        Schema::create('mst_interview_template_kriteria', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Criteria of an interview template, in order');

            $table->unsignedBigInteger('id_template');
            $table->unsignedBigInteger('id_kriteria');
            $table->unsignedSmallInteger('urutan')->comment('1..n');

            $table->primary(['id_template', 'id_kriteria'], 'PK_mst_interview_template_kriteria');
            $table->index('id_kriteria', 'index_mst_interview_template_kriteria_by_kriteria');
            $table->foreign('id_template', 'FK_mst_interview_template_kriteria_to_template')
                ->references('id')->on('mst_interview_template')
                ->onDelete('cascade');
            $table->foreign('id_kriteria', 'FK_mst_interview_template_kriteria_to_kriteria')
                ->references('id')->on('mst_interview_kriteria')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mst_interview_template_kriteria');
        Schema::dropIfExists('mst_interview_template');
    }
};
