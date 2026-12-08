<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rest of the Candidate Profile Form (docs/brief/forms/Candidate Profile Form.txt) on the public application:
 * last education (7), position based on experience as the candidate types it (9), and the birth date the career site
 * asks for (user, 2026-10-20). Nullable: applicants entered before, and HR's manual input, may not have them; POST /apply
 * requires them. kode_posisi stays for HR to map the typed position to the master later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_applied_candidate', function (Blueprint $table) {
            $table->date('tanggal_lahir')->nullable()->after('email')->comment('Birth date');
            $table->string('pendidikan_terakhir', 10)->nullable()->after('is_fresh_graduate')
                ->comment('Last education: SMA/SMK | D3 | D4 | S1 | S2 | S3 (App\Enums\EducationLevel)');
            $table->string('posisi_pengalaman', 100)->nullable()->after('tahun_pengalaman')
                ->comment('Position based on experience, as the candidate typed it; empty for a fresh graduate');
        });
    }

    public function down(): void
    {
        Schema::table('trn_applied_candidate', function (Blueprint $table) {
            $table->dropColumn(['tanggal_lahir', 'pendidikan_terakhir', 'posisi_pengalaman']);
        });
    }
};
