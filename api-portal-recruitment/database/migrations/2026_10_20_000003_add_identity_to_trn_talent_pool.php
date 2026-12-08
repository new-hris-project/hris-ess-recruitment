<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The talent pool recognises the same person by email, and now also by KTP number + birth date, so a blacklisted person
 * is still recognised after changing email. Both are optional and are filled from the candidate's detail row
 * (trn_candidate_detail) when the person is released or blacklisted. no_identitas is stored cleaned (letters and digits
 * only, upper case). Nothing changes in trn_applied_candidate: applicants never give a KTP number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_talent_pool', function (Blueprint $table) {
            $table->string('no_identitas', 30)->nullable()->after('no_hp')->comment('KTP number, cleaned: letters and digits only, upper case');
            $table->date('tanggal_lahir')->nullable()->after('no_identitas');
            $table->index(['no_identitas', 'tanggal_lahir'], 'index_trn_talent_pool_by_identity');
        });
    }

    public function down(): void
    {
        Schema::table('trn_talent_pool', function (Blueprint $table) {
            $table->dropIndex('index_trn_talent_pool_by_identity');
            $table->dropColumn(['no_identitas', 'tanggal_lahir']);
        });
    }
};
