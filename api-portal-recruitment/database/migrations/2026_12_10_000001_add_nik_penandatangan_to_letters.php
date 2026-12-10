<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The user, 2026-12-10: the signer of the MCU letter (the Recruitment Manager) and of the contract letter (the VP HR) is set in
 * HRIS User Group; when the group has more than one member the user picks one. The letters are made from current data each time
 * they are opened (also by the candidate in Portal 2), so the chosen signer is kept with the letter.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_mcu', function (Blueprint $table) {
            $table->string('nik_penandatangan', 20)->nullable()->after('report_url')
                ->comment('NIK of the signer of the MCU letter, chosen in HRIS; NULL = the old rule (Recruitment Manager slot)');
        });
        Schema::table('trn_onboarding', function (Blueprint $table) {
            $table->string('nik_penandatangan', 20)->nullable()->after('revisi_surat')
                ->comment('NIK of the signer of the contract letter, chosen in HRIS; NULL = the old rule (VP HR slot)');
        });
    }

    public function down(): void
    {
        Schema::table('trn_mcu', fn (Blueprint $table) => $table->dropColumn('nik_penandatangan'));
        Schema::table('trn_onboarding', fn (Blueprint $table) => $table->dropColumn('nik_penandatangan'));
    }
};
