<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** trn_talent_request.kode is 13 characters (PTK + YYYYMM + 4 digits); the candidate's reference must fit it. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE trn_applied_candidate MODIFY kode_talent_request VARCHAR(13) NULL COMMENT 	'Talent request (PTK) applied to, trn_talent_request.kode (FK to be added later)'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE trn_applied_candidate MODIFY kode_talent_request VARCHAR(12) NULL COMMENT 'Talent request applied to (FK to be added later)'");
    }
};
