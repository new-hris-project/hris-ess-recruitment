<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Psikotes attempts (the user's call, 2026-10-29): one psikotes account per person (mst_peserta, by email) takes the tests many
 * times: a retest on the same PTK, another PTK, or a batch. Each time is an attempt (trn_psikotes_sesi) with its own tests,
 * schedule, data diri and answers (id_sesi on trn_psikotes / trn_psikotes_isi); old answers stay as history. api-psikotes
 * logs in on, and saves to, the account's latest attempt. A batch attempt reads the tests and schedule from its batch.
 * Every existing participant becomes attempt 1 with all its answers. On the psikotes database (connection psikotes).
 */
return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('psikotes');
        $db = DB::connection('psikotes');

        if (!$schema->hasTable('trn_psikotes_sesi')) {
            $schema->create('trn_psikotes_sesi', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_peserta')->index();
                $table->unsignedInteger('ke');
                $table->string('kode_candidate', 20)->nullable()->index();
                $table->string('kode_ptk', 30)->nullable();
                $table->unsignedBigInteger('id_batch_peserta')->nullable()->index();
                $table->tinyInteger('is_cfit')->nullable();
                $table->tinyInteger('is_papi')->nullable();
                $table->tinyInteger('is_kraeplin')->nullable();
                $table->tinyInteger('is_ist_ra')->nullable();
                $table->tinyInteger('is_ist_zr')->nullable();
                $table->dateTime('tanggal_awal')->nullable();
                $table->dateTime('tanggal_akhir')->nullable();
                // data diri filled at the start of this attempt (api-psikotes update_peserta)
                $table->date('tanggal_tes')->nullable();
                $table->smallInteger('umur')->nullable();
                $table->string('level_edukasi', 100)->nullable();
                $table->string('status_pernikahan', 50)->nullable();
                $table->string('posisi', 255)->nullable();
                $table->string('poh', 255)->nullable();
                $table->dateTime('created_at')->nullable();
                $table->string('created_by', 10)->nullable();
                $table->dateTime('updated_at')->nullable();
                $table->unique(['id_peserta', 'ke']);
            });
        }
        foreach (['trn_psikotes', 'trn_psikotes_isi'] as $answers) {
            if (!$schema->hasColumn($answers, 'id_sesi')) {
                $schema->table($answers, function (Blueprint $table) {
                    $table->unsignedBigInteger('id_sesi')->nullable()->after('id_peserta')->index();
                });
            }
        }

        // attempt 1 of every participant: a batch participant reads its batch, a recruitment candidate its own choice
        $ptk = resolve('db_prefix') . resolve('db_talent_recruitment') . 'trn_candidate';
        $db->statement("
            INSERT INTO trn_psikotes_sesi (id_peserta, ke, kode_candidate, kode_ptk, id_batch_peserta, is_cfit, is_papi, is_kraeplin,
                is_ist_ra, is_ist_zr, tanggal_awal, tanggal_akhir, tanggal_tes, umur, level_edukasi, status_pernikahan, posisi, poh,
                created_at, updated_at)
            SELECT p.id, 1, p.kode_candidate, c.kode_talent_request, p.id_batch_peserta,
                IF(p.id_batch_peserta IS NULL, p.is_cfit, NULL), IF(p.id_batch_peserta IS NULL, p.is_papi, NULL),
                IF(p.id_batch_peserta IS NULL, p.is_kraeplin, NULL), IF(p.id_batch_peserta IS NULL, p.is_ist_ra, NULL),
                IF(p.id_batch_peserta IS NULL, p.is_ist_zr, NULL), IF(p.id_batch_peserta IS NULL, p.tanggal_awal, NULL),
                IF(p.id_batch_peserta IS NULL, p.tanggal_akhir, NULL), p.tanggal_tes, p.umur, p.level_edukasi, p.status_pernikahan,
                p.posisi, p.poh, p.created_at, p.created_at
            FROM mst_peserta p
            LEFT JOIN $ptk c ON c.kode = p.kode_candidate
            WHERE NOT EXISTS (SELECT 1 FROM trn_psikotes_sesi s WHERE s.id_peserta = p.id)
        ");
        foreach (['trn_psikotes', 'trn_psikotes_isi'] as $answers) {
            $db->statement("
                UPDATE $answers t JOIN trn_psikotes_sesi s ON s.id_peserta = t.id_peserta AND s.ke = 1
                SET t.id_sesi = s.id WHERE t.id_sesi IS NULL
            ");
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('psikotes');
        foreach (['trn_psikotes', 'trn_psikotes_isi'] as $answers) {
            $schema->table($answers, function (Blueprint $table) {
                $table->dropIndex(['id_sesi']);
                $table->dropColumn('id_sesi');
            });
        }
        $schema->dropIfExists('trn_psikotes_sesi');
    }
};
