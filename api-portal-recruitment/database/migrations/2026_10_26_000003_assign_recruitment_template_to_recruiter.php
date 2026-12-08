<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A recruitment template now belongs to recruiters instead of org-structure slots: a PTK gets the template of the recruiter assigned
 * to it, else the default template (App\Models\MstRecruitmentTemplateModel::forRecruiter).
 * - mst_recruitment_template.is_default: the template for recruiters without their own; at most one, enforced in the application.
 * - mst_recruitment_template_recruiter (RTR001): the recruiters who use a template; a recruiter (nik) uses one template at most.
 * - mst_recruitment_template_so_detail (slot links) is dropped: slots no longer pick the template.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::table('mst_recruitment_template', function (Blueprint $table) {
            $table->boolean('is_default')->default(false)->after('aktif')->comment('Used by recruiters without their own template; one at most');
        });

        Schema::create('mst_recruitment_template_recruiter', function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Recruiters who use a recruitment template; one template per recruiter');

            $table->string('kode', 10)->primary()->comment('RTR001, generated');
            $table->string('kode_template', 10)->comment('FK to mst_recruitment_template.kode');
            $table->string('nik', 10)->comment('The recruiter, FK to hr_master.mst_biodata.nik');
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            $table->unique('nik', 'unique_mst_recruitment_template_recruiter_by_nik');
            $table->foreign('kode_template', 'FK_mst_recruitment_template_recruiter_to_template')
                ->references('kode')->on('mst_recruitment_template')
                ->onUpdate('cascade')->onDelete('cascade');
            foreach (['nik', 'created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_mst_recruitment_template_recruiter_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });

        Schema::dropIfExists('mst_recruitment_template_so_detail');
    }

    public function down(): void
    {
        Schema::dropIfExists('mst_recruitment_template_recruiter');
        Schema::table('mst_recruitment_template', function (Blueprint $table) {
            $table->dropColumn('is_default');
        });
        // the slot links are not restored: run 2026_10_22_000001_create_recruitment_template's table again if needed
    }
};
