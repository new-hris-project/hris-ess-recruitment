<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * trn_mcu: medical check-ups of a candidate. A second opinion is a new row pointing at the unfit MCU it reviews
 * (id_mcu_sebelumnya). The latest row that is not cancelled decides the MCU step.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::create('trn_mcu', function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Medical check-ups (MCU) of a candidate');

            $table->id();
            $table->string('kode_candidate', 14)->index('index_trn_mcu_by_kode_candidate')->comment('FK to trn_candidate.kode');
            $table->unsignedBigInteger('id_mcu_sebelumnya')->nullable()->comment('Second opinion of this unfit MCU; FK to trn_mcu.id');
            $table->dateTime('tanggal')->comment('Scheduled time');
            $table->string('klinik', 150)->comment('Clinic or hospital, free text');
            $table->text('alamat')->nullable();
            $table->enum('hasil', ['scheduled', 'fit', 'fit_with_note', 'unfit', 'cancelled'])
                ->default('scheduled')->index('index_trn_mcu_by_hasil');
            $table->text('catatan')->nullable()->comment('Required with fit_with_note');
            $table->string('report_url', 255)->nullable()->comment('Path of the clinic\'s PDF on the mcu disk');
            $table->dateTime('recorded_at')->nullable()->comment('When the result was last recorded');

            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            foreach (['created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_trn_mcu_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }

            $table->foreign('kode_candidate', 'FK_trn_mcu_kode_candidate_to_candidate')
                ->references('kode')->on('trn_candidate')
                ->onUpdate('cascade');
            $table->foreign('id_mcu_sebelumnya', 'FK_trn_mcu_id_mcu_sebelumnya_to_mcu')
                ->references('id')->on('trn_mcu');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_mcu');
    }
};
