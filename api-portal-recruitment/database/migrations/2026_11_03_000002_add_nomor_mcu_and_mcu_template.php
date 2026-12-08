<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The MCU cover letter (surat pengantar MCU) is generated as a PDF from current data (the user's design, 2026-11-03):
 * - trn_candidate.nomor_mcu: the letter number, made the first time the letter is generated and kept for every MCU of the
 *   candidate (<running number per year>/C-Rec/MED/<MM>-<YY>). The letter columns of trn_mcu go: the date printed is the day
 *   the letter is generated.
 * - mst_mcu_template (+ _item, _ptk, _recruiter): the examinations the letter lists, assigned like the interview template (the
 *   PTK's, else its recruiter's, else the default). An item with usia_di_atas is listed only for a candidate older than that.
 *   The default template comes from the letter the user sent (EKG only above 40).
 */
return new class extends Migration
{
    /** [nama, usia_di_atas] */
    private const ITEMS = [
        ['Pemeriksaan darah rutin (termasuk SGOT & SGPT)', null],
        ['Urine rutin', null],
        ['Rontgent thorax', null],
        ['Pemeriksaan fisik', null],
        ['Gula darah puasa dan 2 jam setelah makan', null],
        ['EKG (usia >40 tahun)', 40],
    ];

    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->string('nomor_mcu', 30)->nullable()->unique('unique_trn_candidate_nomor_mcu')->after('kode_poh')
                ->comment('MCU letter number <running number per year>/C-Rec/MED/<MM>-<YY>, made at the first letter');
        });

        Schema::table('trn_mcu', function (Blueprint $table) {
            $table->dropUnique('unique_trn_mcu_nomor_surat');
            $table->dropColumn(['nomor_surat', 'tanggal_surat', 'revisi_surat']);
        });

        Schema::create('mst_mcu_template', function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Examinations listed on the MCU letter, per PTK or recruiter, plus the default');

            $table->id();
            $table->string('nama', 150);
            $table->boolean('is_default')->default(false);
            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            foreach (['created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_mst_mcu_template_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });
        Schema::create('mst_mcu_template_item', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('One examination of an MCU template, in order');

            $table->id();
            $table->unsignedBigInteger('id_template')->index('index_mst_mcu_template_item_by_template');
            $table->unsignedSmallInteger('urutan');
            $table->string('nama', 255);
            $table->unsignedTinyInteger('usia_di_atas')->nullable()->comment('Listed only for a candidate older than this; NULL = always');
            $table->foreign('id_template', 'FK_mst_mcu_template_item_to_template')
                ->references('id')->on('mst_mcu_template')->onDelete('cascade');
        });
        Schema::create('mst_mcu_template_ptk', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('MCU template of a PTK (one per PTK)');

            $table->string('kode_talent_request', 13)->primary()->comment('PTK, trn_talent_request.kode');
            $table->unsignedBigInteger('id_template');
            $table->foreign('id_template', 'FK_mst_mcu_template_ptk_to_template')
                ->references('id')->on('mst_mcu_template')->onDelete('cascade');
        });
        Schema::create('mst_mcu_template_recruiter', function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('MCU template of a recruiter (one per recruiter), for their PTKs without their own');

            $table->string('nik', 10)->primary()->comment('Recruiter, FK to hr_master.mst_biodata.nik');
            $table->unsignedBigInteger('id_template');
            $table->foreign('id_template', 'FK_mst_mcu_template_recruiter_to_template')
                ->references('id')->on('mst_mcu_template')->onDelete('cascade');
            $table->foreign('nik', 'FK_mst_mcu_template_recruiter_to_biodata')
                ->references('nik')->on("{$hrMaster}.mst_biodata")->onUpdate('cascade');
        });

        $now = now(resolve('app_timezone'))->format('Y-m-d H:i:s');
        $templateId = DB::table('mst_mcu_template')->insertGetId([
            'nama' => 'Pemeriksaan Kesehatan Standar', 'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('mst_mcu_template_item')->insert(array_map(fn($item, $i) => [
            'id_template' => $templateId, 'urutan' => $i + 1, 'nama' => $item[0], 'usia_di_atas' => $item[1],
        ], self::ITEMS, array_keys(self::ITEMS)));
    }

    public function down(): void
    {
        Schema::dropIfExists('mst_mcu_template_recruiter');
        Schema::dropIfExists('mst_mcu_template_ptk');
        Schema::dropIfExists('mst_mcu_template_item');
        Schema::dropIfExists('mst_mcu_template');

        Schema::table('trn_mcu', function (Blueprint $table) {
            $table->string('nomor_surat', 30)->nullable()->unique('unique_trn_mcu_nomor_surat')->after('report_url')->comment('MCU/<year>/<4 digits>, empty until the letter is issued');
            $table->date('tanggal_surat')->nullable()->after('nomor_surat')->comment('Date of the latest issue of the letter');
            $table->unsignedSmallInteger('revisi_surat')->default(0)->after('tanggal_surat')->comment('How many times the letter was issued again');
        });

        Schema::table('trn_candidate', function (Blueprint $table) {
            $table->dropUnique('unique_trn_candidate_nomor_mcu');
            $table->dropColumn('nomor_mcu');
        });
    }
};
