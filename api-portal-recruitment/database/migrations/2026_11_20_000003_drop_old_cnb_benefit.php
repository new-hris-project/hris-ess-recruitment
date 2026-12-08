<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contract step of 2026_11_19_000003 (C&B proposal benefits by template line): the old benefit master and the old row shape go.
 * Run only after the API that no longer reads mst_cnb_benefit / id_benefit / teks_* is deployed. The 4 old rows were already turned
 * into free text rows (nama + nilai_*) by the expand step, so nothing is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_cnb_proposal_benefit', function (Blueprint $table) {
            // the foreign key to the proposal used the unique (id_cnb_proposal, id_benefit) index: give it its own first
            $table->index('id_cnb_proposal', 'idx_trn_cnb_proposal_benefit_proposal');
        });
        Schema::table('trn_cnb_proposal_benefit', function (Blueprint $table) {
            $table->dropForeign('FK_trn_cnb_proposal_benefit_to_benefit');
            $table->dropUnique('unique_trn_cnb_proposal_benefit_by_benefit');
            $table->dropColumn(['id_benefit', 'teks_current', 'teks_proposal']);
        });
        Schema::dropIfExists('mst_cnb_benefit');
    }

    /** Puts the columns and the master back empty (the old names are not restored). */
    public function down(): void
    {
        Schema::create('mst_cnb_benefit', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100)->unique('unique_mst_cnb_benefit_by_nama');
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->boolean('aktif')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable();
        });
        Schema::table('trn_cnb_proposal_benefit', function (Blueprint $table) {
            $table->unsignedBigInteger('id_benefit')->nullable()->after('id_cnb_proposal');
            $table->text('teks_current')->nullable();
            $table->text('teks_proposal')->nullable();
        });
    }
};
