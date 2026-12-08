<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "How did you hear about us" dropdown of the public application form (GET /source-info), on the existing
 * mst_sumber_kandidat (HR's Source Name list):
 * - tampil_di_portal: the option is offered on the portal form (for now: FR Job Portal, LinkedIn, JobStreet);
 * - urutan: the order on the portal form (a lower number first; ties by name);
 * - a new row FRPORTAL "FR Job Portal".
 * Applicants from before this keep a null source (read as FR Job Portal). Additive only (the dummy DB is shared).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mst_sumber_kandidat', function (Blueprint $table) {
            $table->boolean('tampil_di_portal')->default(false)->after('nama')
                ->comment('1 = offered on the public application form (GET /source-info)');
            $table->unsignedSmallInteger('urutan')->default(100)->after('tampil_di_portal')
                ->comment('Order on the public application form, lower first');
        });

        $now = now();
        DB::table('mst_sumber_kandidat')->insert([
            'kode' => 'FRPORTAL', 'nama' => 'FR Job Portal', 'aktif' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);

        foreach (['FRPORTAL' => 1, 'LINKEDIN' => 2, 'JOBSTREET' => 3] as $kode => $urutan) {
            DB::table('mst_sumber_kandidat')->where('kode', $kode)->update(['tampil_di_portal' => true, 'urutan' => $urutan]);
        }
    }

    public function down(): void
    {
        // an applicant may already point at FRPORTAL: clear it before the row goes
        foreach (['trn_applied_candidate', 'trn_candidate'] as $name) {
            DB::table($name)->where('kode_sumber_kandidat', 'FRPORTAL')->update(['kode_sumber_kandidat' => null]);
        }
        DB::table('mst_sumber_kandidat')->where('kode', 'FRPORTAL')->delete();

        Schema::table('mst_sumber_kandidat', function (Blueprint $table) {
            $table->dropColumn(['tampil_di_portal', 'urutan']);
        });
    }
};
