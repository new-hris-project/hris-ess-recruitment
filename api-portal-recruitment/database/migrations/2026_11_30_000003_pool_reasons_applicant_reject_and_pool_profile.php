<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UAT 2026-11-30:
 * - mst_alasan.kategori gets `pool` (why a person goes to the candidate pool) and `reject` (why the recruiter rejects an applicant),
 *   each with a starting list and a "Lainnya" that needs a note.
 * - trn_applied_candidate: status `rejected` with when, by whom, the reason and the note (Candidate Database → Rejected).
 * - trn_talent_pool: the profile a manual pool entry is typed with, the same as the career-site application (names, domicile,
 *   source, education, experience, last position / company, CV), so Process to a PTK needs nothing more.
 */
return new class extends Migration
{
    private const REASONS = [
        'pool' => [
            'AP01' => 'Masih aktif bekerja',
            'AP02' => 'Menunggu bonus',
            'AP03' => 'Belum ada posisi yang sesuai',
            'AP04' => 'Potensial untuk posisi lain',
            'AP05' => 'Ekspektasi gaji belum sesuai',
            'AP99' => 'Lainnya',
        ],
        'reject' => [
            'AR01' => 'Kualifikasi tidak sesuai',
            'AR02' => 'Pengalaman tidak sesuai',
            'AR03' => 'Pendidikan tidak sesuai',
            'AR04' => 'Usia tidak sesuai',
            'AR05' => 'Domisili tidak sesuai',
            'AR99' => 'Lainnya',
        ],
    ];

    public function up(): void
    {
        DB::statement("ALTER TABLE mst_alasan MODIFY kategori ENUM('umum','offering','pool','reject') NOT NULL DEFAULT 'umum'");
        $now = now(config('app.timezone'));
        foreach (self::REASONS as $kategori => $rows) {
            foreach ($rows as $kode => $nama) {
                DB::table('mst_alasan')->updateOrInsert(['kode' => $kode], [
                    'nama' => $nama, 'kategori' => $kategori, 'wajib_catatan' => str_ends_with($kode, '99'), 'aktif' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        DB::statement("ALTER TABLE trn_applied_candidate MODIFY status ENUM('applied','shortlisted','rejected') NOT NULL DEFAULT 'applied'");
        Schema::table('trn_applied_candidate', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_applied_candidate', 'rejected_at')) {
                $table->dateTime('rejected_at')->nullable()->after('status');
                $table->string('rejected_by', 20)->nullable()->after('rejected_at');
                $table->string('kode_alasan_reject', 10)->nullable()->after('rejected_by')->comment('FK to mst_alasan.kode (kategori reject)');
                $table->string('catatan_reject', 1000)->nullable()->after('kode_alasan_reject');
            }
        });

        Schema::table('trn_talent_pool', function (Blueprint $table) {
            if (!Schema::hasColumn('trn_talent_pool', 'nama_depan')) {
                $table->string('nama_depan', 100)->nullable()->after('nama');
                $table->string('nama_belakang', 100)->nullable()->after('nama_depan');
                $table->string('kode_domisili', 20)->nullable()->after('tanggal_lahir')->comment('mst_provinsi.kode');
                $table->string('kode_sumber_kandidat', 10)->nullable()->after('kode_domisili');
                $table->string('pendidikan_terakhir', 10)->nullable()->after('kode_sumber_kandidat');
                $table->boolean('is_fresh_graduate')->nullable()->after('pendidikan_terakhir');
                $table->decimal('tahun_pengalaman', 4, 1)->nullable()->after('is_fresh_graduate');
                $table->string('kode_posisi', 15)->nullable()->after('tahun_pengalaman')->comment('Last position, mst_posisi.kode (null = typed)');
                $table->string('posisi_pengalaman', 100)->nullable()->after('kode_posisi');
                $table->string('perusahaan_terakhir', 150)->nullable()->after('posisi_pengalaman');
                $table->string('cv_url', 255)->nullable()->after('perusahaan_terakhir');
            }
        });
    }

    public function down(): void
    {
        Schema::table('trn_talent_pool', function (Blueprint $table) {
            $table->dropColumn(['nama_depan', 'nama_belakang', 'kode_domisili', 'kode_sumber_kandidat', 'pendidikan_terakhir',
                'is_fresh_graduate', 'tahun_pengalaman', 'kode_posisi', 'posisi_pengalaman', 'perusahaan_terakhir', 'cv_url']);
        });
        Schema::table('trn_applied_candidate', function (Blueprint $table) {
            $table->dropColumn(['rejected_at', 'rejected_by', 'kode_alasan_reject', 'catatan_reject']);
        });
        DB::table('trn_applied_candidate')->where('status', 'rejected')->update(['status' => 'applied']);
        DB::statement("ALTER TABLE trn_applied_candidate MODIFY status ENUM('applied','shortlisted') NOT NULL DEFAULT 'applied'");
        DB::table('mst_alasan')->whereIn('kategori', ['pool', 'reject'])->delete();
        DB::statement("ALTER TABLE mst_alasan MODIFY kategori ENUM('umum','offering') NOT NULL DEFAULT 'umum'");
    }
};
