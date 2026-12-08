<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recruitment cost per candidate (the user's call, 2026-11-05). mst_recruitment_cost gets is_wajib (a required item blocks Pass of
 * its step) and input_proses (the step where it is typed, set by the user). trn_candidate_cost holds the amounts, keeping the
 * step and the type they were recorded under, so a later master change does not move past costs in the report.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('mst_recruitment_cost', 'is_wajib')) {
            Schema::table('mst_recruitment_cost', function (Blueprint $table) {
                $table->boolean('is_wajib')->default(false)->after('tipe')->comment('Required: Pass of its step waits for the amount');
                $table->enum('input_proses', ['screening', 'interview', 'technical_test', 'psychotest', 'offering', 'mcu', 'onboarding'])
                    ->default('onboarding')->after('is_wajib')->comment('The step where the amount is typed, set by the user');
            });
            DB::table('mst_recruitment_cost')->where('kode', 'RCO001')->update(['is_wajib' => true, 'input_proses' => 'mcu']);
            DB::table('mst_recruitment_cost')->where('kode', 'RCO005')->update(['input_proses' => 'interview']);
        }

        if (!Schema::hasTable('trn_candidate_cost')) {
            Schema::create('trn_candidate_cost', function (Blueprint $table) {
                $table->id();
                $table->string('kode_candidate', 14);
                $table->string('kode_recruitment_cost', 10);
                $table->string('tahapan', 30)->comment('Step when recorded');
                $table->enum('tipe', ['alat_kerja', 'kandidat'])->comment('Cost type when recorded, what the report groups by');
                $table->decimal('jumlah', 15, 2);
                $table->timestamps();
                $table->string('created_by', 20)->nullable();
                $table->string('updated_by', 20)->nullable();

                $table->unique(['kode_candidate', 'kode_recruitment_cost'], 'UQ_candidate_cost_candidate_item');
                $table->foreign('kode_candidate', 'FK_candidate_cost_kode_candidate')
                    ->references('kode')->on('trn_candidate')->onUpdate('cascade')->onDelete('cascade');
                $table->foreign('kode_recruitment_cost', 'FK_candidate_cost_kode_recruitment_cost')
                    ->references('kode')->on('mst_recruitment_cost')->onUpdate('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trn_candidate_cost');
        if (Schema::hasColumn('mst_recruitment_cost', 'is_wajib')) {
            Schema::table('mst_recruitment_cost', fn(Blueprint $table) => $table->dropColumn(['is_wajib', 'input_proses']));
        }
    }
};
