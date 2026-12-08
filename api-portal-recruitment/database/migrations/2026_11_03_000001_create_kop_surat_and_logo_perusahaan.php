<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Letterheads (kop surat) in the hr_master database, shared by every letter of a company (first user: the MCU letter).
 * - mst_logo_perusahaan: a logo as plain base64 (no data: prefix; the image type is read from the bytes). Seeded with the First Resources logo of the MCU letter template
 *   (database/data/logo-first-resources.jpg).
 * - mst_kop_surat: one row per company: the company printed in the header, two addresses with their city (address 1 and its
 *   city are required: the letter's place and the reply address come from them), whether the addresses show in the header
 *   (without them the header is the company name only) and the logo. Seeded for every company with the Jakarta and Pekanbaru
 *   offices (the user's call, 2026-11-03).
 */
return new class extends Migration
{
    private const KOTA_1 = 'Jakarta';
    private const ALAMAT_1 = "APL Tower – Central Park, 28th Floor Podomoro City, Jl. Letjend S. Parman Kav. 28,\n"
        . 'Grogol-Petamburan, Jakarta 11470 Telp (021) 29298888, Fax (021) 29298878';
    private const KOTA_2 = 'Pekanbaru';
    private const ALAMAT_2 = "Surya Dumai Group Building, 5th Floor, Jl. Jend. Sudirman No. 395, Pekanbaru 28116\n"
        . 'Telp.: (0761) 32888, Fax.: (0761) 32700';

    public function up(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');

        Schema::create("{$hrMaster}.mst_logo_perusahaan", function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Company logos for letterheads');

            $table->id();
            $table->longText('logo')->comment('Plain base64 of the image (no data: prefix)');
        });

        Schema::create("{$hrMaster}.mst_kop_surat", function (Blueprint $table) use ($hrMaster) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_general_ci';
            $table->comment('Letterhead per company: addresses with their city and the logo');

            $table->id();
            $table->string('kode_perusahaan', 5)->unique('unique_mst_kop_surat_kode_perusahaan')
                ->comment('Company printed in the header, FK to mst_perusahaan.kode');
            $table->string('kota_alamat_1', 50)->comment('City of address 1: the place of the letter');
            $table->text('alamat_1')->comment('Address 1: in the header and the reply address of letters');
            $table->string('kota_alamat_2', 50)->nullable();
            $table->text('alamat_2')->nullable();
            $table->boolean('show_alamat_di_kop')->default(true)->comment('0 = the header shows the company name only');
            $table->unsignedBigInteger('id_logo')->nullable()->comment('FK to mst_logo_perusahaan.id; NULL = no logo');

            $table->dateTime('created_at')->nullable();
            $table->string('created_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');
            $table->dateTime('updated_at')->nullable();
            $table->string('updated_by', 10)->nullable()->comment('NIK, FK to hr_master.mst_biodata.nik');

            $table->foreign('kode_perusahaan', 'FK_mst_kop_surat_to_perusahaan')
                ->references('kode')->on("{$hrMaster}.mst_perusahaan")
                ->onUpdate('cascade');
            $table->foreign('id_logo', 'FK_mst_kop_surat_to_logo')
                ->references('id')->on("{$hrMaster}.mst_logo_perusahaan");
            foreach (['created_by', 'updated_by'] as $column) {
                $table->foreign($column, "FK_mst_kop_surat_{$column}_to_biodata")
                    ->references('nik')->on("{$hrMaster}.mst_biodata")
                    ->onUpdate('cascade');
            }
        });

        $logo = base64_encode(file_get_contents(database_path('data/logo-first-resources.jpg')));
        $idLogo = DB::table("{$hrMaster}.mst_logo_perusahaan")->insertGetId(['logo' => $logo]);

        $now = now(resolve('app_timezone'))->format('Y-m-d H:i:s');
        $rows = DB::table("{$hrMaster}.mst_perusahaan")->orderBy('kode')->pluck('kode')->map(fn($kode) => [
            'kode_perusahaan' => $kode,
            'kota_alamat_1' => self::KOTA_1,
            'alamat_1' => self::ALAMAT_1,
            'kota_alamat_2' => self::KOTA_2,
            'alamat_2' => self::ALAMAT_2,
            'show_alamat_di_kop' => true,
            'id_logo' => $idLogo,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();
        DB::table("{$hrMaster}.mst_kop_surat")->insert($rows);
    }

    public function down(): void
    {
        $hrMaster = config('database.connections.hr_master_2026.database');
        Schema::dropIfExists("{$hrMaster}.mst_kop_surat");
        Schema::dropIfExists("{$hrMaster}.mst_logo_perusahaan");
    }
};
