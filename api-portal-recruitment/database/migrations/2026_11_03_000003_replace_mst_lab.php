<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The partner labs are replaced by the list in "Databased Alamat PT & alamat MCU.xlsx" (columns H and I, the user's call,
 * 2026-11-03), coded LAB001 onwards in the file's order. The file has two "RSUD Sambas" at different addresses; the second is
 * named after its kelurahan. A lab an MCU still points at cannot go: it stays, inactive, and keeps its code. down() does not
 * bring the old labs back.
 */
return new class extends Migration
{
    /** [nama, alamat] */
    private const LABS = [
        ['LABKLIN KF DENPASAR', 'JL. DIPONEGORO NO.125 DAUH PURI KLOD, DENPASAR BARAT - KOTA DENPASR, BALI'],
        ['LABKLIN KF CILEGON', 'JL. SULTAN AGENG TIRTA YASA NO.12C, MASIGIT, KEC. CILEGON, KOTA CILEGON, BANTEN 42414'],
        ['LABKLIN KF SERANG', 'JL. AHMAD YANI NO. 94-96, DESA/KELURAHAN SUMUR PECUNG, KEC. SERANG, KOTA SERANG, PROVINSI BANTEN. KODE POS: 42117'],
        ['LABKLIN KF PAMULANG', 'JL. SILIWANGI BLOK E NO.8, PAMULANG BARAT., KEC. PAMULANG, KOTA TANGERANG SELATAN, BANTEN 15417'],
        ['LABKLIN KF CILACAP', 'JL. GATOT SUBROTO NO.59, TAMBAKSARI, SIDANEGARA, KEC. CILACAP TENGAH, KABUPATEN CILACAP, JAWA TENGAH 53212'],
        ['LABKLIN KF YOGYA ADISUCIPTO', 'JL. LAKSDA ADISUCIPTO NO.63A, CATURTUNGGAL, KEC. DEPOK, KABUPATEN SLEMAN, DAERAH ISTIMEWA YOGYAKARTA 55281'],
        ['LABKLIN KF BANDUNG DIPONEGORO', 'JL. DIPONEGORO NO.40, CITARUM, KEC. BANDUNG WETAN, KOTA BANDUNG, JAWA BARAT 40115'],
        ['LABKLIN KF SOREANG', 'JL. RAYA SOREANG NO.6A, PAMEKARAN, KEC. SOREANG, KABUPATEN BANDUNG, JAWA BARAT 40912'],
        ['LABKLIN KF CIREBON', 'JL. TUPAREV NO.85E, SUTAWINANGUN, KEDAWUNG, CIREBON, JAWA BARAT 45153'],
        ['LABKLIN KF MAJALENGKA', 'JL. JATISAMPAY NO. 37, DESA/KELURAHAN MAJALENGKA WETAN BERADA DI MAJALENGKA, KABUPATEN MAJALENGKA, JAWA BARAT.'],
        ['LABKLIN KF SUBANG', 'JL. OTTO ISKANDARDINATA NO.184, KARANGANYAR, KEC. SUBANG, KABUPATEN SUBANG, JAWA BARAT 41211'],
        ['LABKLIN KF GARUT', 'JL. KABUPATEN NO. 04, RT 1/RW 1, PAMINGGIR, KEC. GARUT KOTA, KABUPATEN GARUT, JAWA BARAT'],
        ['LABKLIN KF SINGAPARNA', 'JL. RAYA TIMUR NO.148,DESA SUKAMULYA, KEC. SINGAPARNA, TASIKMALAYA, JAWA BARAT 46416'],
        ['LABKLIN KF TASIKMALAYA', 'JL. DR. SUKARDJO NO.92, RT 001/ RW 001, KEL. PANGLAYUNGAN, KEC. CIPEDES, TASIKMALAYA, JAWA BARAT 46112'],
        ['LABKLIN KF BOGOR', 'JL. IR. H. JUANDA NO.30, PALEDANG, KECAMATAN BOGOR TENGAH, KOTA BOGOR, JAWA BARAT 16122'],
        ['LABKLIN KF CIANJUR', 'JL. DR. MUWARDI NO. 150 E, DESA/KELURAHAN BOJONGHERANG, KEC. CIANJUR, KAB. CIANJUR, PROVINSI JAWA BARAT 43216'],
        ['LABKLIN KF SUKABUMI', 'JL. VETERAN II NO.2, SELABATU, KEC. CIKOLE, KOTA SUKABUMI, JAWA BARAT 43114'],
        ['LABKLIN KF CIBUBUR', 'JL ALTERNATIF CIBUBUR, RUKO CITYWALK III CITRA GRAN, JATIKARYA KEC. JATISAMPURNA, RT.005/RW.011, JATIKARYA, BEKASI, KOTA BEKASI, JAWA BARAT 17435'],
        ['LABKLIN KF CIKARANG', 'JL. KASUARI RAYA, RUKO PANCENONGAN BLOK A NO 20, MEKARMUKTI , CIKARANG UTARA, KAB. BEKASI, JAWA BARAT 17530'],
        ['LABKLIN KF KARAWANG', 'JL. BHARATA RAYA BLOK O1 NO. 1 CLUSTER KARAWANG GREENVILLAGE KEL. SUKALUYU KEC. TELUKJAMBE TIMUR KAB. KARAWANG'],
        ['LABKLIN KF PURWAKARTA', 'JL. VETERAN NO.5, RT.66/RW.2, NAGRI KALER, KEC. PURWAKARTA, KABUPATEN PURWAKARTA, JAWA BARAT 41115'],
        ['LABKLIN KF SEMARANG SUTOMO', 'JL. DR. SUTOMO NO.03, BARUSARI, KEC. SEMARANG SEL., KOTA SEMARANG, JAWA TENGAH 50245'],
        ['LABKLIN KF SOLO YOSO', 'JL. YOSODIPURO NO.102, MANGKUBUMEN, KEC. BANJARSARI, KOTA SURAKARTA, JAWA TENGAH 57139'],
        ['LABORATORIUM KIMIA FARMA MADIUN', 'JL. MAYJEN SUNGKONO NO.101, NAMBANGAN LOR, KEC. MANGUHARJO, KOTA MADIUN, JAWA TIMUR 63129'],
        ['LABKLIN KF BANGKALAN', 'JL. JOKOTOLE NO.5A, RW. 04, KRATON, KEC. BANGKALAN, KABUPATEN BANGKALAN, JAWA TIMUR 69111'],
        ['LABKLIN KF SURABAYA DARMO', 'JL. RAYA DARMO NO. 6, KELURAHAN DR. SOETOMO, KEC. TEGALSARI, KOTA SURABAYA. JAWA TIMUR'],
        ['LABKLIN KF JEMBER', 'Jl. Kalimantan No. 37, Sumbersari, Jember'],
        ['LABKLIN KF KEBAYORAN', 'JALAN KEBAYORAN LAMA NO.50, RT.1/RW.1, GROGOL UTARA, KEBAYORAN LAMA, RT.1/RW.1, GROGOL SEL., KEC. KBY. LAMA, KOTA JAKARTA SELATAN, DAERAH KHUSUS IBUKOTA JAKARTA 12210'],
        ['LABKLIN KF CIKINI', 'GEDUNG MENTENG HUIS JL. CIKINI RAYA NO.2, RT.13/RW.5, CIKINI, KEC. MENTENG, KOTA JAKARTA PUSAT, DAERAH KHUSUS IBUKOTA JAKARTA 10330'],
        ['LABKLIN KF KF DAMAI BALIKPAPAN', 'Jl. MT Haryono No.72, RT./001, Damai, Kec. Balikpapan Kota, Kota Balikpapan, Kalimantan Timur 75115'],
        ['LABKLIN KF PONTIANAK', 'JL. JENDRAL AHMAD YANI , NO, 61 A-61B, KEL. BANGKA BELITUNG LAUT, KEC. PONTIANAK TENGGARA, KOTA PONTIANAK, KALIMANTAN BARAT'],
        ['LABKLIN KF BANJARMASIN', 'JL. S. PARMAN NO.42, ANTASAN BESAR, KEC. BANJARMASIN TENGAH, KOTA BANJARMASIN, KALIMANTAN SELATAN 70123'],
        ['LABKLIN KF PALANGKARAYA', 'JL. DIPONEGORO NO K6-K7, LANGKAI, KEC. PAHANDUT, KOTA PALANGKA RAYA, KALIMANTAN TENGAH. 73111'],
        ['LABKLIN KF KUPANG', 'JLN. W.J. LALAMENTIK NO. 96 OEBOBO KUPANG'],
        ['LABKLIN KF MATARAM', 'JL. SRIWIJAYA NO. 69, SAPTA MARGA, KEC. CAKRANEGARA, KOTA MATARAM, NUSA TENGGARA BARAT 83232'],
        ['LABKLIN KF AMBON', 'JL. DIPONEGORO, KEL AHUSEN, SIRIMAU, KOTA AMBON, MALUKU 97127'],
        ['LABKLIN KF KENDARI', 'JL. H. ABDUL SILONDAE NO.1, MANDONGA, KEC. MANDONGA, KOTA KENDARI, SULAWESI TENGGARA 93111'],
        ['LABKLIN KF MAKASSAR', 'JL. AHMAD YANI NO.17-19, PATTUNUANG, KEC. WAJO, KOTA MAKASSAR, SULAWESI SELATAN 9017'],
        ['LABKLIN KF MANADO SARIO', 'JL. AHMAD YANI NO.26, SARIO TUMPAAN, KEC. SARIO, KOTA MANADO, SULAWESI UTARA 95114'],
        ['LABKLIN KF TERNATE', 'JL. HASAN ESA NO.151, TAKOMA, TERNATE TENGAH, KOTA TERNATE, MALUKU UTARA'],
        ['LABKLIN KF ACEH', 'Jl. T Polem No. 166-174 Desa/Kel Laksana, Kec Kuta Alam, Kota Banda Aceh'],
        ['LABKLIN KF MEDAN', 'JL. PALANG MERAH NO.32, A U R, KEC. MEDAN MAIMUN, KOTA MEDAN, SUMATERA UTARA 20111'],
        ['LABKLIN KF MEDAN KARTINI', 'JL. R.A. KARTINI NOMOR 1, KEL. MADRAS HULU, KEC. MEDAN POLONIA, KOTA MEDAN, SUMATERA UTARA'],
        ['LABKLIN KF PEKANBARU', 'JL. JENDERAL AHMAD YANI NO 102 A & 102 B , KEL. PULAU KAROMAH , KEC. SUKAJADI , KOTA PEKANBARU'],
        ['LABKLIN KF PADANG', 'JL. PERINTIS KEMERDEKAAN NO.11, SAWAHAN, KEC. PADANG TIM., KOTA PADANG, SUMATERA BARAT 25171'],
        ['LABKLIN KF JAMBI', 'JL. HOS COKROAMINOTO NO. 38-39 KELURAHAN PAYO LEBAR. KECAMATAN JELUTUNG , KOTA JAMBI 36136'],
        ['LABKLIN KF LUBUK LINGGAU', 'JL. YOS SUDARSO NO. 104, KEL. CEREME TABA, KEC. LUBUK LINGGAU TIMUR II , KOTA LUBUK LINGGAU , PROV SUMATERA SELATAN'],
        ['LABKLIN KF PALEMBANG', 'JL. JENDERAL SUDIRMAN NO 879 RT 015/06 , RUKO NOMOR 4 , DUA-PULUH ILIR TIGA, KEC ILIR TIMUR SATU , KOTA PALEMBANG , PROV SUMATERA SELATAN'],
        ['LABKLIN KF BENGKULU', 'JL. S. PARMAN NO.113, KEBUN KENANGA, KEL, PADANG JATI, KEC. RATU SAMBAN, KOTA BENGKULU, BENGKULU 38222'],
        ['LABKLIN KF LAMPUNG', 'JL. GAJAH MADA NO. 60/41 RT 004 RW 00 KEL. KOTA BARU, KEC. TANJUNG KARANG TIMUR, KOTA BANDAR LAMPUNG , PROV LAMPUNG'],
        ['LABKLIN KF BATAM NAGOYA', 'JL. IMAM BONJOL-KAMPUNG UTAMA NO.59, LUBUK BAJA KOTA, KEC. LUBUK BAJA, KOTA BATAM, RIAU 29444'],
        ['LABKLIN KF PAMEDAN', 'JL. RAJA ALI HAJI NO. 7-8 KEL. SUNGAI JANG, KEC. BUKIT BESTARI, KOTA TANJUNG PINANG , PROV. KEPULAUAN RIAU'],
        ['LABKLIN KF MALANG', 'JL. KAWI NO.22 A, KAUMAN, KEC. KLOJEN, KOTA MALANG, JAWA TIMUR 65116'],
        ['RSUD Nunukan', 'Jl. Ujang Fatimah No.1, Binusan, Kec. Nunukan, Kabupaten Nunukan, Kalimantan Utara 77482'],
        ['Laboratorium Klinik Bunda Thamrin', 'Jalan Wan Dahlan Ibrahim No.11 Kel.Sukajadi Kec.Dumai Kota, Kota Dumai'],
        ['Laboratorium Neo Sigma Sampit', 'Jl. Mt. Haryono, Mentawa Baru Hulu, Kec. Mentawa Baru Ketapang, Kabupaten Kotawaringin Timur, Kalimantan Tengah 74312'],
        ['RSUD Sambas', 'Jl. Merdeka No.300, Jagur, Kec. Sambas, Kabupaten Sambas, Kalimantan Barat 79463'],
        ['Naray Hospital', 'Jl. Dr. Wahidin No.98-99, Purnama, Kec. Dumai Bar., Kota Dumai, Riau 28823'],
        ['RS Prima Pekanbaru', 'Jl. Bima No. 1, Kel. Delima, Kec. Binawidya, Kota Pekanbaru, Provinsi Riau. 28292'],
        ['Laboratorium Klinik Anugerah', 'No.54 B, Jl. Gatot Subroto, Rantauprapat, Kec. Rantau Utara, Kab. Labuhanbatu, Sumatera Utara 21411'],
        ['Tirta Medical Center Sangatta', 'Jl. Wolter Monginsidi No.RT 09, Sangatta Utara, Kec. Sangatta Utara, Kabupaten Kutai Timur, Kalimantan Timur 75683'],
        ['RS Marina Permata Batulicin', 'Jl. Raya Kodeco No.KM.4, Sari Gadung, Kec. Simpang Empat, Kabupaten Tanah Bumbu, Kalimantan Selatan 72211'],
        ['RSUD Gusti Abdul Gani', 'Jl.Trans Kalimantan No.Km. 4, Nanga Bulik, Kec. Bulik, Kabupaten Lamandau, Kalimantan Tengah 74161'],
        ['RSUD M. Th. Djaman', 'Jl. Jend. Sudirman, Bunut, Kec. Kapuas, Kabupaten Sanggau, Kalimantan Barat 78561'],
        ['RSU Eshmun', 'Jl. Marelan Raya No.173A, Tanah Enam Ratus, Kec. Medan Marelan, Kota Medan, Sumatera Utara 20244'],
        ['RSUD Dr. Achmad Diponegoro', 'Jl. Kom Yos Sudarso, Putussibau Kota, Kec. Putussibau Utara, Kabupaten Kapuas Hulu, Kalimantan Barat 78753'],
        ['Rumah Sakit Fatima', 'Jl. Jend. Sudirman No.27, Mulia Baru, Kec. Delta Pawan, Kabupaten Ketapang, Kalimantan Barat 78811'],
        ['RSUD Sambas (Tumuk Manggis)', 'Jl. Pendidikan, Tumuk Manggis, Kec. Sambas, Kabupaten Sambas, Kalimantan Barat 79463'],
        ['RSUD Ratu Aji Putri Botung', 'Jalan Jalur Dua No.KM, RW.No.9, Nenang, Penajam, Kabupaten Penajam Paser Utara, Kalimantan Timur 76142'],
        ['RS Inanta', 'Jl. Sisingamangaraja No.85-87, Sitamiang, Kec. Padangsidimpuan Sel., Kota Padang Sidempuan, Sumatera Utara 22711'],
    ];

    public function up(): void
    {
        $used = DB::table('trn_mcu')->distinct()->pluck('kode_lab')->all();
        DB::table('mst_lab')->whereNotIn('kode', $used)->delete();
        DB::table('mst_lab')->whereIn('kode', $used)->update(['aktif' => false]);

        $now = now(resolve('app_timezone'))->format('Y-m-d H:i:s');
        $number = 0;
        $rows = [];
        foreach (self::LABS as [$nama, $alamat]) {
            do {
                $kode = 'LAB' . str_pad((string) ++$number, 3, '0', STR_PAD_LEFT);
            } while (in_array($kode, $used, true));
            $rows[] = ['kode' => $kode, 'nama' => $nama, 'alamat' => $alamat, 'telp' => null, 'aktif' => true, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('mst_lab')->insert($rows);
    }

    public function down(): void
    {
        $used = DB::table('trn_mcu')->distinct()->pluck('kode_lab')->all();
        DB::table('mst_lab')->whereNotIn('kode', $used)->whereIn('nama', array_column(self::LABS, 0))->delete();
    }
};
