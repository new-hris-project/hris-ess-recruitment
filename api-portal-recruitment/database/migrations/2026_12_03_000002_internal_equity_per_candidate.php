<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UAT 2026-12-03: Internal Equity belongs to one candidate's offering (every C&B proposal version of that candidate, and its C&B
 * approval), not one global set. mst_internal_equity becomes trn_internal_equity with kode_candidate; an upload replaces only that
 * candidate's rows. The global rows cannot be given to a candidate, so they are dropped. SQL for the servers:
 * docs/sql/2026-12-03-internal-equity-per-candidate.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mst_internal_equity') && !Schema::hasTable('trn_internal_equity')) {
            DB::table('mst_internal_equity')->delete();
            Schema::rename('mst_internal_equity', 'trn_internal_equity');
        }
        Schema::table('trn_internal_equity', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_internal_equity', 'kode_candidate')) {
                $table->string('kode_candidate', 14)->after('id')->comment('FK to trn_candidate.kode: the candidate whose C&B proposals it is shown on');
                $table->index(['kode_candidate', 'urutan'], 'idx_trn_internal_equity_candidate');
                $table->foreign('kode_candidate', 'FK_trn_internal_equity_kode_candidate_to_candidate')
                    ->references('kode')->on('trn_candidate')->onUpdate('cascade')->onDelete('cascade');
            }
        });
        // the order index of the global set is covered by (kode_candidate, urutan)
        if (Schema::hasIndex('trn_internal_equity', 'idx_mst_internal_equity_urutan')) {
            Schema::table('trn_internal_equity', fn(Blueprint $table) => $table->dropIndex('idx_mst_internal_equity_urutan'));
        }
        DB::statement("ALTER TABLE trn_internal_equity COMMENT = 'Internal Equity of a candidate (UAT 2026-12-03): salary ranges shown on its C&B proposals and C&B approval, uploaded by payroll; an upload replaces the candidate''s rows'");
    }

    public function down(): void
    {
        Schema::table('trn_internal_equity', function (Blueprint $table) {
            $table->dropForeign('FK_trn_internal_equity_kode_candidate_to_candidate');
            $table->dropIndex('idx_trn_internal_equity_candidate');
            $table->dropColumn('kode_candidate');
        });
        Schema::rename('trn_internal_equity', 'mst_internal_equity');
        Schema::table('mst_internal_equity', fn(Blueprint $table) => $table->index('urutan', 'idx_mst_internal_equity_urutan'));
    }
};
