<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When and by whom the current recruiter was assigned (the latest assignment wins; earlier ones are not kept). Existing rows
 * are filled from created_at / created_by, the closest we have.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_job_vacancy', function (Blueprint $table) {
            $table->dateTime('assigned_at')->nullable()->after('nik_recruiter')->comment('When the current recruiter was assigned');
            $table->string('assigned_by', 10)->nullable()->after('assigned_at')->comment('NIK who assigned the current recruiter, FK to hr_master.mst_biodata.nik');

            $hrMaster = config('database.connections.hr_master_2026.database');
            $table->foreign('assigned_by', 'FK_trn_job_vacancy_assigned_by_to_biodata')
                ->references('nik')->on("{$hrMaster}.mst_biodata")
                ->onUpdate('cascade');
        });

        DB::table('trn_job_vacancy')->update(['assigned_at' => DB::raw('created_at'), 'assigned_by' => DB::raw('created_by')]);
    }

    public function down(): void
    {
        Schema::table('trn_job_vacancy', function (Blueprint $table) {
            $table->dropForeign('FK_trn_job_vacancy_assigned_by_to_biodata');
            $table->dropColumn(['assigned_at', 'assigned_by']);
        });
    }
};
