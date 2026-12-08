<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the HRIS new employee draft needs at stage 3, collected by the recruitment (UAT 2026-11-26):
 * - trn_onboarding.tanggal_mulai: the employee's start date (HRIS tanggal_awal), typed by payroll at onboarding; null = the join
 *   date. Never before the join date. The PPh start and the BPJS membership date follow it (the cutoff rule).
 * - trn_onboarding.masa_percobaan_bulan: the probation of an onboarding without an offering (Permanent only); with an offering it
 *   comes from the offer letter. Probation > 0 sends the employee as PRB (Probation), 0 as PMN.
 * - trn_onboarding.spt_process / spt13 / spt18: the last SPT income of an employee who moves in mid-year, all three or none.
 * - trn_candidate_family.tambahan_bpjs_kes: the family members added to the BPJS Kesehatan as additional (at most 5), picked at
 *   the offering.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_onboarding', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_onboarding', 'tanggal_mulai')) $table->date('tanggal_mulai')->nullable()->after('tanggal_bergabung');
            if (!Schema::hasColumn('trn_onboarding', 'masa_percobaan_bulan')) $table->unsignedSmallInteger('masa_percobaan_bulan')->nullable()->after('durasi_kontrak_bulan');
            if (!Schema::hasColumn('trn_onboarding', 'spt_process')) $table->date('spt_process')->nullable()->after('tanggal_mulai');
            if (!Schema::hasColumn('trn_onboarding', 'spt13')) $table->decimal('spt13', 18, 2)->nullable()->after('spt_process');
            if (!Schema::hasColumn('trn_onboarding', 'spt18')) $table->decimal('spt18', 18, 2)->nullable()->after('spt13');
        });
        if (!Schema::hasColumn('trn_candidate_family', 'tambahan_bpjs_kes')) {
            Schema::table('trn_candidate_family', function (Blueprint $table) {
                $table->boolean('tambahan_bpjs_kes')->default(false)->after('pekerjaan');
            });
        }
    }

    public function down(): void
    {
        Schema::table('trn_onboarding', fn(Blueprint $table) => $table->dropColumn(['tanggal_mulai', 'masa_percobaan_bulan', 'spt_process', 'spt13', 'spt18']));
        Schema::table('trn_candidate_family', fn(Blueprint $table) => $table->dropColumn('tambahan_bpjs_kes'));
    }
};
