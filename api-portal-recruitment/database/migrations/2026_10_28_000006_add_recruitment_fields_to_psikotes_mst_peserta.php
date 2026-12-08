<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Psikotes for a recruitment candidate without a batch (the user's call, 2026-10-28: batches are for psikotes outside the PTK
 * recruitment, with their own menu later). The participant itself holds what a batch holds otherwise: the tests given (is_*)
 * and the schedule (tanggal_awal..tanggal_akhir, always set by HR), plus the candidate (kode_candidate). id_batch_peserta becomes
 * optional; a participant with a batch keeps reading the batch (api-psikotes login / getInfo).
 * On the psikotes database (connection psikotes).
 */
return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('psikotes');
        if ($schema->hasColumn('mst_peserta', 'kode_candidate')) return;

        // Laravel 10 has no change() without doctrine/dbal; the foreign key allows NULL as it is
        DB::connection('psikotes')->statement('ALTER TABLE mst_peserta MODIFY id_batch_peserta BIGINT UNSIGNED NULL');

        $schema->table('mst_peserta', function (Blueprint $table) {
            $table->string('kode_candidate', 20)->nullable()->after('id_batch_peserta')->index();
            $table->tinyInteger('is_cfit')->nullable()->after('kode_candidate');
            $table->tinyInteger('is_papi')->nullable()->after('is_cfit');
            $table->tinyInteger('is_kraeplin')->nullable()->after('is_papi');
            $table->tinyInteger('is_ist_ra')->nullable()->after('is_kraeplin');
            $table->tinyInteger('is_ist_zr')->nullable()->after('is_ist_ra');
            $table->dateTime('tanggal_awal')->nullable()->after('is_ist_zr');
            $table->dateTime('tanggal_akhir')->nullable()->after('tanggal_awal');
        });
    }

    public function down(): void
    {
        Schema::connection('psikotes')->table('mst_peserta', function (Blueprint $table) {
            $table->dropIndex(['kode_candidate']);
            $table->dropColumn(['kode_candidate', 'is_cfit', 'is_papi', 'is_kraeplin', 'is_ist_ra', 'is_ist_zr', 'tanggal_awal', 'tanggal_akhir']);
        });
        // rows without a batch must be gone before this
        DB::connection('psikotes')->statement('ALTER TABLE mst_peserta MODIFY id_batch_peserta BIGINT UNSIGNED NOT NULL');
    }
};
