<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * UAT 2026-12-01: the recruitment manager picks who gets a screening CV in the Shortlist (any employees, not only the PTK's creator
 * and approvers), and the first of them to decide decides. trn_candidate_screening_reviewer.peran gets `user` for an employee who
 * is neither; `level` stays for older reviews.
 */
return new class extends Migration
{
	public function up(): void
	{
		DB::statement("ALTER TABLE trn_candidate_screening_reviewer MODIFY peran ENUM('requester','approver','user') NOT NULL"
			. " COMMENT 'requester = the PTK creator, approver = a PTK approver, user = any other employee picked in the Shortlist'");
	}

	public function down(): void
	{
		DB::table('trn_candidate_screening_reviewer')->where('peran', 'user')->update(['peran' => 'approver']);
		DB::statement("ALTER TABLE trn_candidate_screening_reviewer MODIFY peran ENUM('requester','approver') NOT NULL"
			. " COMMENT 'requester = the PTK creator (also when they are an approver)'");
	}
};
