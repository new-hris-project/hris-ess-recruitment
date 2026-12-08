<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Interview templates are assigned to PTKs and recruiters instead of org-structure slots (the user's call, 2026-10-28). An
 * interviewer gets the template of the PTK, else of the PTK's recruiter, else the default. Everything a session is scored
 * with lives on the template, nothing in code:
 * - mst_interview_template: the scale (skor_min..skor_max), the scoring guide per score (panduan_skor), the average above which
 *   each recommendation applies (batas_lanjut, batas_pertimbangkan; at or below both = tidak_lanjut) and the minimum length of
 *   the note an interviewer writes when their recommendation differs from that rule (min_karakter_catatan).
 * - mst_interview_template_kriteria.bobot: the weight of a criterion in the average, set on the template only (interviewers
 *   never see it); NULL = the same weight as the others.
 * - mst_interview_template_ptk / _recruiter: one template per PTK and per recruiter.
 * - trn_interview_interviewer / trn_interview_score: an interviewer keeps the rules and weights they were added with.
 * The slot templates are deleted and the default template is created from "1. INTERVIEW FORM.xlsx" (sheet
 * "Interview form (Revisi) sikap"). down() restores the columns, not the deleted templates.
 */
return new class extends Migration
{
    private const GUIDE = [
        ['skor' => 1, 'label' => 'Kurang', 'deskripsi' => 'Belum menunjukkan kompetensi & perilaku yang dibutuhkan; jawaban tidak relevan; tidak mampu memberikan contoh yang memadai.'],
        ['skor' => 2, 'label' => 'Cukup', 'deskripsi' => 'Menunjukkan sebagian kompetensi atau perilaku yang dibutuhkan, tetapi contoh, tindakan, atau hasil yang disampaikan masih terbatas.'],
        ['skor' => 3, 'label' => 'Baik', 'deskripsi' => 'Menunjukkan kompetensi dan perilaku sesuai kebutuhan jabatan, disertai contoh pengalaman dan hasil yang relevan.'],
        ['skor' => 4, 'label' => 'Sangat Baik', 'deskripsi' => 'Menunjukkan kompetensi & perilaku secara kuat, contoh konkret, tindakan serta hasil atau dampak yang memberikan nilai tambah.'],
    ];

    private const KRITERIA = [
        ['Technical Fit', 'Competency', 'Penguasaan pengetahuan dan keterampilan teknis sesuai bidang pekerjaan, kemampuan menangani masalah teknis, serta menerapkan pengetahuan untuk meningkatkan efektivitas dan kualitas hasil kerja.'],
        ['Culture Fit', 'Commitment', 'Kerja tuntas; konsisten memenuhi komitmen kerja; menyelesaikan tugas tanpa harus diingatkan berulang kali; tetap menuntaskan pekerjaan meskipun menghadapi kendala.'],
        ['Culture Fit', 'Character', 'Jujur dan transparan dalam menyampaikan informasi & hasil pekerjaan; disiplin terhadap aturan; bertanggung jawab atas tindakan dan kesalahan; konsisten antara ucapan dan tindakan.'],
        ['Culture Fit', 'Complementary', 'Aktif membantu rekan kerja; berbagi informasi yang dibutuhkan tim; responsif terhadap kebutuhan lintas departemen; berkontribusi pada pencapaian target bersama.'],
        ['Culture Fit', 'Drive', 'Inisiatif tanpa menunggu instruksi; cepat mencari solusi; proaktif mengatasi hambatan; mengusulkan perbaikan proses kerja.'],
        ['Culture Fit', 'Deliver', 'Kecepatan eksekusi; menyelesaikan pekerjaan sebelum deadline; mencapai target sesuai atau melebihi KPI; menghasilkan pekerjaan yang akurat dan minim revisi.'],
        ['Leadership (apabila memiliki subordinate)', 'Direct', 'Memberikan arahan kerja yang jelas; memantau progres dan pencapaian target anggota tim; memberikan feedback dan bimbingan; mendorong pengembangan kemampuan anggota tim.'],
        ['Leadership (apabila memiliki subordinate)', 'Decide', 'Mengambil keputusan secara tepat waktu; menggunakan data dan fakta sebagai dasar keputusan; mempertimbangkan risiko dan dampak keputusan; bertanggung jawab atas hasil keputusan yang diambil.'],
    ];

    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::table('mst_interview_template', function (Blueprint $table) {
            $table->dropForeign('FK_mst_interview_template_to_so_detail');
            $table->dropUnique('unique_mst_interview_template_by_slot');
            $table->dropColumn('id_struktur_organisasi_detail');
        });
        Schema::table('mst_interview_template', function (Blueprint $table) {
            $table->unsignedTinyInteger('skor_min')->default(1)->after('is_default')->comment('Lowest score of the scale');
            $table->unsignedTinyInteger('skor_max')->default(4)->after('skor_min')->comment('Highest score of the scale');
            $table->json('panduan_skor')->nullable()->after('skor_max')->comment('Scoring guide: [{skor, label, deskripsi}]');
            $table->decimal('batas_lanjut', 4, 2)->nullable()->after('panduan_skor')
                ->comment('Average above which the rule recommends lanjut; NULL = no rule');
            $table->decimal('batas_pertimbangkan', 4, 2)->nullable()->after('batas_lanjut')
                ->comment('Average above which the rule recommends pertimbangkan (else tidak_lanjut); NULL = no rule');
            $table->unsignedSmallInteger('min_karakter_catatan')->default(0)->after('batas_pertimbangkan')
                ->comment('Minimum length of the note when the recommendation differs from the rule');
        });
        Schema::table('mst_interview_template_kriteria', function (Blueprint $table) {
            $table->decimal('bobot', 6, 2)->nullable()->after('urutan')->comment('Weight in the average; NULL = the same as the others');
        });

        Schema::create('mst_interview_template_ptk', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Interview template of a PTK (one per PTK)');

            $table->string('kode_talent_request', 13)->primary()->comment('PTK, trn_talent_request.kode');
            $table->unsignedBigInteger('id_template');
            $table->foreign('id_template', 'FK_mst_interview_template_ptk_to_template')
                ->references('id')->on('mst_interview_template')->onDelete('cascade');
        });
        Schema::create('mst_interview_template_recruiter', function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Interview template of a recruiter (one per recruiter), for their PTKs without their own');

            $table->string('nik', 10)->primary()->comment('Recruiter, FK to hr_master.mst_biodata.nik');
            $table->unsignedBigInteger('id_template');
            $table->foreign('id_template', 'FK_mst_interview_template_recruiter_to_template')
                ->references('id')->on('mst_interview_template')->onDelete('cascade');
            $table->foreign('nik', 'FK_mst_interview_template_recruiter_to_biodata')
                ->references('nik')->on("{$hrMaster}.mst_biodata")->onUpdate('cascade');
        });

        Schema::table('trn_interview_interviewer', function (Blueprint $table) {
            $table->unsignedTinyInteger('skor_min')->default(0)->after('peran')->comment('Lowest score of this interviewer scale');
            $table->json('aturan')->nullable()->after('skor_max')
                ->comment('Rules copied from the template when added: {batas_lanjut, batas_pertimbangkan, min_karakter_catatan, panduan_skor}');
            $table->text('catatan_rekomendasi')->nullable()->after('rekomendasi')
                ->comment('Why the recommendation differs from the rule; required then');
        });
        Schema::table('trn_interview_score', function (Blueprint $table) {
            $table->decimal('bobot', 6, 2)->nullable()->after('skor')->comment('Weight copied from the template; NULL = the same as the others');
        });

        // the slot templates go; the default comes from the interview form
        DB::table('mst_interview_template')->delete();
        $now = now('Asia/Jakarta')->format('Y-m-d H:i:s');
        $templateId = DB::table('mst_interview_template')->insertGetId([
            'nama' => 'Form Penilaian Wawancara',
            'is_default' => true,
            'skor_min' => 1,
            'skor_max' => 4,
            'panduan_skor' => json_encode(self::GUIDE),
            'batas_lanjut' => 3,
            'batas_pertimbangkan' => 2,
            'min_karakter_catatan' => 20,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        foreach (self::KRITERIA as $i => [$header, $subheader, $deskripsi]) {
            $kriteriaId = DB::table('mst_interview_kriteria')->insertGetId([
                'header' => $header, 'subheader' => $subheader, 'deskripsi' => $deskripsi, 'aktif' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('mst_interview_template_kriteria')->insert(['id_template' => $templateId, 'id_kriteria' => $kriteriaId, 'urutan' => $i + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('trn_interview_score', fn(Blueprint $table) => $table->dropColumn('bobot'));
        Schema::table('trn_interview_interviewer', fn(Blueprint $table) => $table->dropColumn(['skor_min', 'aturan', 'catatan_rekomendasi']));
        Schema::dropIfExists('mst_interview_template_recruiter');
        Schema::dropIfExists('mst_interview_template_ptk');
        Schema::table('mst_interview_template_kriteria', fn(Blueprint $table) => $table->dropColumn('bobot'));
        Schema::table('mst_interview_template', function (Blueprint $table) {
            $table->dropColumn(['skor_min', 'skor_max', 'panduan_skor', 'batas_lanjut', 'batas_pertimbangkan', 'min_karakter_catatan']);
        });
        $hrMaster = config('database.connections.hr_master_2026.database');
        Schema::table('mst_interview_template', function (Blueprint $table) use ($hrMaster) {
            $table->unsignedBigInteger('id_struktur_organisasi_detail')->nullable()->after('id')
                ->unique('unique_mst_interview_template_by_slot')
                ->comment('FK to hr_master.mst_struktur_organisasi_detail.id; NULL on the default template');
            $table->foreign('id_struktur_organisasi_detail', 'FK_mst_interview_template_to_so_detail')
                ->references('id')->on("{$hrMaster}.mst_struktur_organisasi_detail");
        });
    }
};
