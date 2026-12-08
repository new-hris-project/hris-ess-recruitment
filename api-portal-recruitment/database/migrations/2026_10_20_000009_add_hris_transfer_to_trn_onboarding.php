<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transfer of a posted onboarding to HRIS: the id of the new employee draft that api-hris made (hr_transaksi.trn_new_employee.id,
 * another system's table, so no FK) and when it was sent. The draft is approved or cancelled in HRIS; we only keep the pointer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_onboarding', function (Blueprint $table) {
            $table->unsignedBigInteger('hris_draft_id')->nullable()->unique('unique_trn_onboarding_by_hris_draft_id')->after('revisi_surat')
                ->comment('Id of the new employee draft in api-hris (trn_new_employee.id), set by the transfer');
            $table->dateTime('transferred_at')->nullable()->after('hris_draft_id')->comment('When the draft was sent to HRIS');
        });
    }

    public function down(): void
    {
        Schema::table('trn_onboarding', function (Blueprint $table) {
            $table->dropUnique('unique_trn_onboarding_by_hris_draft_id');
            $table->dropColumn(['hris_draft_id', 'transferred_at']);
        });
    }
};
