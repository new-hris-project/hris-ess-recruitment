<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Source Name of a candidate found outside the job portal (LinkedIn, JobStreet, ...), shown on Candidate Data:
 * - mst_sumber_kandidat: the list HR keeps in Recruitment Setup;
 * - trn_applied_candidate.kode_sumber_kandidat: picked by HR on a manual applicant (portal applicants have none: FR Job Portal);
 * - trn_candidate.kode_sumber_kandidat: copied from the applicant when it is picked.
 * Candidates picked from an applicant HR entered were marked career_portal; they become manual_input (Talent Search).
 * Additive only (the dummy DB is shared with the deployed server).
 */
return new class extends Migration
{
    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::create('mst_sumber_kandidat', function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Where HR found a candidate outside the job portal (LinkedIn, JobStreet, ...)');

            $table->string('kode', 10)->primary();
            $table->string('nama', 100);
            $table->boolean('aktif')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            foreach (['created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_mst_sumber_kandidat_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });

        $now = now();
        DB::table('mst_sumber_kandidat')->insert(array_map(fn($row) => [
            'kode' => $row[0], 'nama' => $row[1], 'aktif' => true, 'created_at' => $now, 'updated_at' => $now,
        ], [['LINKEDIN', 'LinkedIn'], ['JOBSTREET', 'JobStreet'], ['GLINTS', 'Glints'], ['KALIBRR', 'Kalibrr'], ['REFERRAL', 'Referral']]));

        foreach (['trn_applied_candidate' => 'kode_talent_request', 'trn_candidate' => 'sumber'] as $name => $after) {
            Schema::table($name, function (Blueprint $table) use ($name, $after) {
                $table->string('kode_sumber_kandidat', 10)->nullable()->after($after)
                    ->comment('Source Name when HR found the person outside the job portal, FK to mst_sumber_kandidat');
                $table->foreign('kode_sumber_kandidat', "FK_{$name}_to_sumber_kandidat")
                    ->references('kode')->on('mst_sumber_kandidat')->onUpdate('cascade');
            });
        }

        DB::table('trn_candidate as c')
            ->join('trn_applied_candidate as a', 'a.kode', '=', 'c.kode_applied_candidate')
            ->whereNotNull('a.created_by')
            ->where('c.sumber', 'career_portal')
            ->update(['c.sumber' => 'manual_input']);
    }

    public function down(): void
    {
        foreach (['trn_applied_candidate', 'trn_candidate'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropForeign("FK_{$name}_to_sumber_kandidat");
                $table->dropColumn('kode_sumber_kandidat');
            });
        }
        Schema::dropIfExists('mst_sumber_kandidat');
    }
};
