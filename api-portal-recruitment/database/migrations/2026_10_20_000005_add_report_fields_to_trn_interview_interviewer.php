<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The written part of an interviewer's report (brief form "Interview Report", items 6 to 9). The scores, and the decision
 * (Lulus / Tidak Lulus / KIV = rekomendasi: lanjut / tidak_lanjut / pertimbangkan) were already there. All optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trn_interview_interviewer', function (Blueprint $table) {
            $table->text('kesimpulan_penilaian')->nullable()->after('rekomendasi')->comment('Kesimpulan Penilaian');
            $table->text('informasi_tambahan')->nullable()->after('kesimpulan_penilaian')->comment('Informasi Tambahan');
            $table->text('remarks')->nullable()->after('informasi_tambahan')->comment('Catatan / Remarks');
            $table->text('catatan_tambahan')->nullable()->after('remarks')->comment('Additional Notes / Remarks');
        });
    }

    public function down(): void
    {
        Schema::table('trn_interview_interviewer', function (Blueprint $table) {
            $table->dropColumn(['kesimpulan_penilaian', 'informasi_tambahan', 'remarks', 'catatan_tambahan']);
        });
    }
};
