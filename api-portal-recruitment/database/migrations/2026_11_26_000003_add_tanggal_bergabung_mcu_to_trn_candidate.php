<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The join date can change at the MCU step (UAT 40, 2026-11-26). trn_candidate.tanggal_bergabung stays the one picked on the
 * offering page before the C&B proposal (the C&B proposal and the offer letter keep it); tanggal_bergabung_mcu is the date HR
 * updates at the MCU step, and the onboarding starts from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('trn_candidate', 'tanggal_bergabung_mcu')) return;

        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->date('tanggal_bergabung_mcu')->nullable()->after('tanggal_bergabung');
        });
    }

    public function down(): void
    {
        Schema::table('trn_candidate', fn(Blueprint $table) => $table->dropColumn('tanggal_bergabung_mcu'));
    }
};
