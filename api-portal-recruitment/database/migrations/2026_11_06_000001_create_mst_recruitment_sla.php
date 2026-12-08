<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * mst_recruitment_sla: the lead time a PTK of each location should take, in working days from its approval to the offering's Pass
 * (spec 2026-11-06-recruitment-dashboard-design.md). Seeded with every hr_master location: the OF... locations 29 days, the
 * others 13 (the user's call). A location added later gets its row from GET /recruitment-sla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mst_recruitment_sla')) return;

        Schema::create('mst_recruitment_sla', function (Blueprint $table) {
            $table->id();
            $table->string('lokasi', 10)->unique()->comment('hr_master mst_lokasi.kode (no FK: another database)');
            $table->unsignedSmallInteger('lead_time_ptk')->comment('Working days from the PTK approval to the offering Pass');
            $table->timestamps();
            $table->string('created_by', 20)->nullable();
            $table->string('updated_by', 20)->nullable();
        });

        $now = now(resolve('app_timezone'));
        $lokasi = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_lokasi')->orderBy('kode')->pluck('kode');
        DB::table('mst_recruitment_sla')->insert($lokasi->map(fn($kode) => [
            'lokasi' => $kode, 'lead_time_ptk' => str_starts_with($kode, 'OF') ? 29 : 13, 'created_at' => $now, 'updated_at' => $now,
        ])->all());
    }

    public function down(): void
    {
        Schema::dropIfExists('mst_recruitment_sla');
    }
};
