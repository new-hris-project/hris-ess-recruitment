<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Satu baris medical template (satu tipe medical): aturan klaim saldo yang dibuat dari baris ini. Dikelola di api-hris; aturan
 * klaim di sini sama dengan App\Models\TemplateMedicalDetailModel di api-hris supaya mobile dan web memberi hasil yang sama.
 * Saldo ikut baris yang membuatnya (trn_saldo_medical.id_template_medical_detail), bukan template yang aktif sekarang.
 */
class TemplateMedicalDetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_mst.'mst_template_medical_detail';
    }

    public function expense(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TemplateMedicalExpenseModel', 'id_template_medical_detail', 'id');
    }

    public function template(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TemplateMedicalModel', 'id_template_medical', 'id');
    }

    /** trn_keluarga.relasi pasangan dan anak. */
    public const RELASI_PASANGAN = ['Istri', 'Suami', 'Suami/Istri'];
    public const RELASI_ANAK = ['Anak'];

    /** Anak yang lahir dalam sekian hari sebelum tanggal kwitansi persalinan dianggap bayi yang sedang diklaim, tidak ikut dihitung. */
    public const HARI_BAYI_BARU = 60;

    /** [kode => true] tipe persalinan / melahirkan (dikenali dari nama, mst_medical_type tidak punya penanda), dibaca sekali per request. */
    private static $kode_persalinan = null;

    /** Apakah baris ini untuk tipe persalinan: karyawan pria hanya untuk istrinya, karyawan wanita hanya untuk dirinya, tanpa anak. */
    public static function is_persalinan($detail): bool
    {
        if (!isset(self::$kode_persalinan)) {
            self::$kode_persalinan = MedicalTypeModel::get(['kode', 'medical_type'])
                ->filter(fn($t) => str_contains(strtolower($t->medical_type ?? ''), 'persalinan') || str_contains(strtolower($t->medical_type ?? ''), 'melahirkan'))
                ->mapWithKeys(fn($t) => [(string)$t->kode => true])->all();
        }

        return isset(self::$kode_persalinan[(string)$detail->kode_medical]);
    }

    /** Anak hidup yang sudah ada sebelum persalinan pada [tanggal] (kwitansi): semua anak tanpa syarat lain, kecuali yang lahir dalam HARI_BAYI_BARU hari terakhir. */
    public static function anak_sebelum_persalinan(?Collection $keluarga, string $tanggal): int
    {
        $batas = Carbon::parse($tanggal)->subDays(self::HARI_BAYI_BARU);

        return ($keluarga ?? collect())->filter(fn($row) => in_array($row->relasi, self::RELASI_ANAK)
            && (!isset($row->tanggal_lahir) || Carbon::parse($row->tanggal_lahir)->lt($batas)))->count();
    }

    /** Persalinan baris ini sudah tidak ditanggung: max_anak terisi dan anak yang sudah ada sebelumnya >= max_anak. */
    public static function persalinan_penuh($detail, ?Collection $keluarga, string $tanggal): bool
    {
        return self::is_persalinan($detail) && isset($detail->max_anak) && self::anak_sebelum_persalinan($keluarga, $tanggal) >= $detail->max_anak;
    }

    /** Apakah karyawan bergender [jenis_kelamin] boleh klaim baris ini untuk dirinya sendiri (persalinan: karyawan pria tidak). */
    public static function boleh_sendiri($detail, ?string $jenis_kelamin): bool
    {
        return (bool)$detail->allow_self && !(self::is_persalinan($detail) && strtoupper((string)$jenis_kelamin) === 'L');
    }

    /** Gender karyawan yang boleh klaim untuk keluarga (pasangan dan anak): laki_laki (default, karyawan wanita hanya untuk dirinya), perempuan, semua. */
    public const KLAIM_KELUARGA_OLEH = ['laki_laki' => 'L', 'perempuan' => 'P', 'semua' => null];

    /** Siapa yang klaim untuk keluarga bila suami-istri sama-sama karyawan: suami / istri / masing_masing (tanpa aturan khusus). */
    public const PASANGAN_KARYAWAN = ['suami' => 'L', 'istri' => 'P', 'masing_masing' => null];

    /** [kode => true] status pernikahan "Belum Nikah", dibaca sekali per request. */
    private static $kode_belum_menikah = null;

    /**
     * Keluarga hidup karyawan [nik] (urut tanggal_lahir) dan karyawan aktif yang jadi pasangannya, untuk aturan pasien.
     * Hasil: ['keluarga' => [nik => Collection trn_keluarga], 'aktif' => [nik => true]].
     */
    public static function data_keluarga(string $nik): array
    {
        $keluarga = KeluargaModel::where('nik', $nik)->where('hidup', 1)->orderBy('tanggal_lahir')->get();

        $nik_pasangan = $keluarga->whereIn('relasi', self::RELASI_PASANGAN)->pluck('nik_karyawan')->filter()->unique()->values()->all();
        $aktif = empty($nik_pasangan) ? [] : BiodataModel::whereIn('nik', $nik_pasangan)
            ->where(fn($q) => $q->whereNull('tanggal_resign')->orWhere('tanggal_resign', '0000-00-00'))
            ->pluck('nik')->map(fn($item) => (string)$item)->flip()->map(fn() => true)->all();

        return ['keluarga' => [$nik => $keluarga], 'aktif' => $aktif];
    }

    /**
     * Anggota keluarga yang boleh klaim baris ini pada [tanggal] (karyawan sendiri tidak termasuk). Pasangan: yang pertama menurut
     * tanggal_nikah. Anak: dari yang tertua, dicek max_umur_anak (umur pada [tanggal]), anak_belum_menikah, anak_tidak_bekerja,
     * anak_pelajar, lalu diambil max_anak pertama. [tanggung_keluarga] false = karyawan hanya untuk dirinya sendiri.
     */
    public static function keluarga_berhak($detail, ?Collection $keluarga, string $tanggal, bool $tanggung_keluarga): array
    {
        $berhak = [];
        if (!isset($keluarga) || !$tanggung_keluarga) {
            return $berhak;
        }

        if ($detail->allow_spouse) {
            $pasangan = $keluarga->whereIn('relasi', self::RELASI_PASANGAN)->sortBy('tanggal_nikah')->first();
            if (isset($pasangan)) {
                $berhak[] = $pasangan;
            }
        }

        if ($detail->allow_child && !self::is_persalinan($detail)) {
            if (!isset(self::$kode_belum_menikah)) {
                self::$kode_belum_menikah = StatusPernikahanModel::where('nama', 'Belum Nikah')->pluck('kode')->flip()->all();
            }

            $tanggal_cek = Carbon::parse($tanggal);
            $anak = [];
            foreach ($keluarga as $row) {
                if (!in_array($row->relasi, self::RELASI_ANAK)) {
                    continue;
                }
                if (isset($detail->max_umur_anak) && (!isset($row->tanggal_lahir) || (int) abs(Carbon::parse($row->tanggal_lahir)->diffInYears($tanggal_cek)) >= $detail->max_umur_anak)) {
                    continue;
                }
                // an empty status (not filled in HRIS; the ESS copy keeps '') is unknown, not married (12-12-2026)
                if ($detail->anak_belum_menikah && (string) ($row->kode_status_pernikahan ?? '') !== '' && !isset(self::$kode_belum_menikah[$row->kode_status_pernikahan])) {
                    continue;
                }
                // anak dengan nik_karyawan bekerja di perusahaan ini
                if ($detail->anak_tidak_bekerja && ($row->is_working || isset($row->nik_karyawan))) {
                    continue;
                }
                if ($detail->anak_pelajar && (!$row->is_student || (isset($row->student_until) && $row->student_until < $tanggal))) {
                    continue;
                }
                $anak[] = $row;
            }

            if (isset($detail->max_anak)) {
                $anak = array_slice($anak, 0, $detail->max_anak);
            }
            $berhak = array_merge($berhak, $anak);
        }

        return $berhak;
    }

    /** Kode tipe karyawan yang boleh klaim keluarga di baris ini (tipe_karyawan_keluarga dipisah koma); kosong = semua tipe. */
    public static function tipe_keluarga($detail): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string)($detail->tipe_karyawan_keluarga ?? '')))));
    }

    /** Kode tipe karyawan [nik] (trn_riwayat_tipe_karyawan) yang berlaku pada [tanggal], null bila tidak ada. */
    public static function tipe_karyawan(string $nik, string $tanggal): ?string
    {
        static $cache = [];
        $key = $nik . '|' . $tanggal;
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = TrnRiwayatTipeKaryawanModel::where('nik', $nik)
                ->whereDate('tanggal_awal', '<=', $tanggal)
                ->where(fn($q) => $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>=', $tanggal))
                ->orderByDesc('tanggal_awal')
                ->value('kode_tipe_karyawan');
        }

        return $cache[$key];
    }

    /**
     * Apakah tipe karyawan [nik] pada [tanggal] (tanggal kwitansi) boleh klaim keluarga di baris ini (tipe_karyawan_keluarga, mis. PMN =
     * hanya permanen). Dicek saat klaim, bukan saat generate: karyawan yang diangkat permanen langsung bisa. Sama dengan api-hris.
     */
    public static function tipe_boleh_keluarga($detail, string $nik, string $tanggal): bool
    {
        $tipe = self::tipe_keluarga($detail);

        return empty($tipe) || in_array(self::tipe_karyawan($nik, $tanggal), $tipe, true);
    }

    /** Nama tipe karyawan yang boleh klaim keluarga di baris ini, huruf kecil (mis. ["permanent"]), untuk pesan. */
    public static function nama_tipe_keluarga($detail): array
    {
        $kode = self::tipe_keluarga($detail);

        return empty($kode) ? [] : TipeKaryawanModel::whereIn('kode', $kode)->pluck('nama')->map(fn($n) => strtolower((string)$n))->values()->all();
    }

    /** Apakah karyawan bergender [jenis_kelamin] (L / P) boleh klaim untuk keluarga menurut klaim_keluarga_oleh baris ini. */
    public static function gender_boleh_keluarga($detail, ?string $jenis_kelamin): bool
    {
        $gender = self::KLAIM_KELUARGA_OLEH[$detail->klaim_keluarga_oleh ?? 'laki_laki'] ?? null;

        return !isset($gender) || strtoupper((string)$jenis_kelamin) === $gender;
    }

    /**
     * Apakah karyawan [nik] boleh klaim untuk keluarga menurut klaim_keluarga_oleh lalu pasangan_karyawan baris ini: bila pasangannya juga karyawan aktif,
     * hanya pasangan yang disebut setting yang klaim untuk keluarga, yang lain hanya untuk dirinya sendiri.
     */
    public static function tanggung_keluarga($detail, string $nik, ?string $jenis_kelamin, array $keluarga, array $aktif): bool
    {
        if (!self::gender_boleh_keluarga($detail, $jenis_kelamin)) {
            return false;
        }
        // persalinan karyawan wanita hanya untuk dirinya sendiri
        if (self::is_persalinan($detail) && strtoupper((string)$jenis_kelamin) !== 'L') {
            return false;
        }

        $penanggung = self::PASANGAN_KARYAWAN[$detail->pasangan_karyawan ?? 'suami'] ?? null;
        if (!isset($penanggung) || $jenis_kelamin === $penanggung) {
            return true;
        }

        $pasangan = isset($keluarga[$nik]) ? $keluarga[$nik]->whereIn('relasi', self::RELASI_PASANGAN)->sortBy('tanggal_nikah')->first() : null;

        return !isset($pasangan) || !isset($pasangan->nik_karyawan) || !isset($aktif[(string)$pasangan->nik_karyawan]);
    }

    /** Apakah pasien boleh klaim baris ini pada tanggal kwitansi [tgl_dokumen], [id_keluarga] null = karyawan sendiri. */
    public static function cek_pasien($detail, string $nik, ?string $jenis_kelamin, $id_keluarga, string $tgl_dokumen, array $data, &$reason = null): bool
    {
        $reason = null;

        if (empty($id_keluarga)) {
            if (!$detail->allow_self) {
                $reason = __('domain.this_medical_type_cannot_be_claimed_for_yourself_00f2af');
                return false;
            }
            if (!self::boleh_sendiri($detail, $jenis_kelamin)) {
                $reason = __('domain.maternity_claims_for_male_employees_must_be_for_your_wife_e97809');
                return false;
            }
            return true;
        }

        $keluarga = $data['keluarga'][$nik] ?? collect();
        $row = $keluarga->firstWhere('id', (int)$id_keluarga);
        if (!isset($row)) {
            $reason = __('domain.family_member_not_found_7aa87f');
            return false;
        }

        $relasi_boleh = (in_array($row->relasi, self::RELASI_PASANGAN) && $detail->allow_spouse)
            || (in_array($row->relasi, self::RELASI_ANAK) && $detail->allow_child);
        if (!$relasi_boleh) {
            $reason = __('domain.this_medical_type_cannot_be_claimed_for_this_family_member_a0458a');
            return false;
        }

        if (!self::tipe_boleh_keluarga($detail, $nik, $tgl_dokumen)) {
            $reason = __('domain.family_claims_for_this_medical_type_are_for_value_employees_only_3c81d2', ['arg1' => implode(' / ', self::nama_tipe_keluarga($detail))]);
            return false;
        }

        if (self::is_persalinan($detail) && strtoupper((string)$jenis_kelamin) !== 'L') {
            $reason = __('domain.maternity_claims_from_female_employees_are_for_yourself_only_722cf2');
            return false;
        }

        if (!self::gender_boleh_keluarga($detail, $jenis_kelamin)) {
            $reason = $detail->klaim_keluarga_oleh === 'perempuan'
                ? __('domain.family_claims_for_this_medical_type_are_made_by_female_employees_only_e0f863')
                : __('domain.family_claims_for_this_medical_type_are_made_by_male_employees_only_09e6c7');
            return false;
        }

        if (!self::tanggung_keluarga($detail, $nik, $jenis_kelamin, $data['keluarga'], $data['aktif'])) {
            $reason = __('domain.family_claims_are_made_by_the_value_both_spouses_are_employees_a4de0e', ['arg1' => ($detail->pasangan_karyawan === 'istri' ? __('domain.wife') : __('domain.husband'))]);
            return false;
        }

        foreach (self::keluarga_berhak($detail, $keluarga, $tgl_dokumen, true) as $item) {
            if ($item->id == $row->id) {
                return true;
            }
        }

        $reason = __('domain.this_family_member_does_not_meet_the_criteria_of_this_medical_type_606e69');
        return false;
    }

    /** Batas umur kwitansi: tidak di masa depan, dan [tanggal_submit] - [tgl_dokumen] paling lama batas_hari_klaim hari (null = tanpa batas). */
    public static function cek_batas_klaim($detail, string $tgl_dokumen, string $tanggal_submit, &$reason = null): bool
    {
        $reason = null;

        if ($tgl_dokumen > $tanggal_submit) {
            $reason = __('domain.document_date_cannot_be_in_the_future_c22f63');
            return false;
        }

        if (isset($detail->batas_hari_klaim) && (int) abs(Carbon::parse($tgl_dokumen)->diffInDays(Carbon::parse($tanggal_submit))) > $detail->batas_hari_klaim) {
            $reason = __('domain.the_receipt_must_not_be_older_than_value_days_1b7329', ['arg1' => ($detail->batas_hari_klaim)]);
            return false;
        }

        return true;
    }

    /** Semua expense klaim harus di whitelist baris; whitelist kosong = semua expense tipe medical baris ini. */
    public static function cek_expense($detail, array $kode_expense, &$reason = null): bool
    {
        $reason = null;
        $kode_expense = array_values(array_unique(array_map('strval', $kode_expense)));

        $whitelist = $detail->expense->pluck('kode_expense')->map(fn($item) => (string)$item)->all();

        if (empty($whitelist)) {
            $type = MedicalExpenseModel::whereIn('kode', $kode_expense)->pluck('kode_medical_type', 'kode')->all();
            foreach ($kode_expense as $kode) {
                if (($type[$kode] ?? null) !== $detail->kode_medical) {
                    $reason = __('domain.expense_value_is_not_covered_by_this_medical_type_bc6632', ['arg1' => ($kode)]);
                    return false;
                }
            }
            return true;
        }

        foreach ($kode_expense as $kode) {
            if (!in_array($kode, $whitelist)) {
                $reason = __('domain.expense_value_is_not_covered_by_this_medical_type_bc6632', ['arg1' => ($kode)]);
                return false;
            }
        }

        return true;
    }

    /** Klaim yang dihitung frekuensinya (tidak dibatalkan): [kode_medical_type => Collection] untuk karyawan [nik]. */
    public static function klaim_medical(string $nik): array
    {
        return TrnMedicalModel::where('nik', $nik)->whereNull('canceled_at')
            ->get(['id', 'nik', 'kode_medical_type', 'id_keluarga', 'tgl_dokumen', 'approved_hrd_at', 'rejected_superior_at', 'rejected_hrd_at'])
            ->groupBy('kode_medical_type')->all();
    }

    /**
     * Jumlah dan interval klaim baris. [saldo] = saldo yang dipakai (periodenya = periode hitungan).
     * max_klaim: klaim di periode itu yang tidak ditolak (pending ikut dihitung), per pasien bila mode_sharing per_person.
     * interval_bulan: bulan sejak kwitansi klaim terakhir yang sudah di-approve HRD (NIK dan tipe sama).
     * [klaim] dari klaim_medical (null = dimuat di sini). [berikutnya] diisi tanggal pertama yang diizinkan interval, atau null.
     */
    public static function cek_frekuensi($detail, $saldo, string $nik, string $kode_medical, $id_keluarga, string $tgl_dokumen, &$reason = null, ?Collection $klaim = null, &$berikutnya = null): bool
    {
        $reason = null;
        $berikutnya = null;

        if (!isset($detail->max_klaim) && !isset($detail->interval_bulan)) {
            return true;
        }

        $klaim = $klaim ?? (self::klaim_medical($nik)[$kode_medical] ?? collect());

        if (isset($detail->interval_bulan)) {
            $terakhir = $klaim->filter(fn($item) => isset($item->approved_hrd_at) && !isset($item->rejected_hrd_at))->max('tgl_dokumen');

            if (isset($terakhir)) {
                $berikutnya = Carbon::parse($terakhir)->addMonthsNoOverflow((int)$detail->interval_bulan)->format('Y-m-d');
                if ($tgl_dokumen < $berikutnya) {
                    $reason = __('domain.next_claim_is_allowed_from_value_00c9f7', ['arg1' => ($berikutnya)]);
                    return false;
                }
            }
        }

        if (isset($detail->max_klaim) && isset($saldo)) {
            $jumlah = $klaim->filter(function ($item) use ($saldo, $detail, $id_keluarga) {
                if (isset($item->rejected_superior_at) || isset($item->rejected_hrd_at)) {
                    return false;
                }
                if ($item->tgl_dokumen < $saldo->start_date || $item->tgl_dokumen > $saldo->exp_date) {
                    return false;
                }
                return $detail->mode_sharing !== 'per_person' || $item->id_keluarga == $id_keluarga;
            })->count();

            if ($jumlah >= $detail->max_klaim) {
                $reason = __('domain.maximum_value_claim_s_in_this_period_has_been_reached_4cfdd0', ['arg1' => ($detail->max_klaim)]);
                return false;
            }
        }

        return true;
    }

    /** Apakah baris ini butuh jumlah hari (ada batas expense per hari). */
    public static function butuh_hari($detail): bool
    {
        return $detail->expense->contains(fn($item) => isset($item->max_amount) && $item->tipe_cap === 'per_day');
    }

    /** Total klaim setelah batas per expense: per_claim membatasi total expense, per_day membatasi max_amount x [hari]. */
    public static function hitung_klaim($detail, array $items, $hari, &$reason = null): ?float
    {
        $reason = null;

        $total_per_expense = [];
        foreach ($items as $item) {
            $kode = (string)($item['kode_expense'] ?? $item['id_expense'] ?? '');
            $total_per_expense[$kode] = ($total_per_expense[$kode] ?? 0) + (float)$item['jumlah_klaim'];
        }

        $cap = $detail->expense->keyBy(fn($item) => (string)$item->kode_expense);

        $total = 0;
        foreach ($total_per_expense as $kode => $jumlah) {
            $item_cap = $cap[$kode] ?? null;
            if (isset($item_cap) && isset($item_cap->max_amount)) {
                if ($item_cap->tipe_cap === 'per_day') {
                    if (!isset($hari) || !is_numeric($hari) || $hari <= 0) {
                        $reason = __('domain.total_days_is_required_b39abd');
                        return null;
                    }
                    $jumlah = min($jumlah, $item_cap->max_amount * $hari);
                } else {
                    $jumlah = min($jumlah, $item_cap->max_amount);
                }
            }
            $total += $jumlah;
        }

        return $total;
    }

    /**
     * Total klaim di bawah baris template saldo [saldo_klaim], dicek berurutan: batas umur kwitansi, pasien, saldo per orang,
     * whitelist expense, jumlah & interval klaim, batas per expense, prorate kamar rawat inap ([biaya_kamar] per hari di atas hak kamar),
     * lalu dibatasi sisa saldo. Sama dengan total_klaim api-hris.
     * Hasil: total, atau null dan [reason] terisi.
     */
    public static function total_klaim($detail, Collection $saldo_klaim, $biodata, string $kode_medical, $id_keluarga, string $tgl_dokumen, string $tanggal_submit, array $items, $hari, &$reason = null, bool $refuse_over_plafon = false, $biaya_kamar = null): ?int
    {
        $reason = null;

        if (!self::cek_batas_klaim($detail, $tgl_dokumen, $tanggal_submit, $reason)) {
            return null;
        }

        $data = self::data_keluarga((string)$biodata->nik);
        if (!self::cek_pasien($detail, (string)$biodata->nik, $biodata->jenis_kelamin, $id_keluarga, $tgl_dokumen, $data, $reason)) {
            return null;
        }

        // persalinan hanya sampai anak ke-max_anak (semua anak terdaftar, tanpa syarat umur / status)
        if (self::persalinan_penuh($detail, $data['keluarga'][(string)$biodata->nik] ?? null, $tgl_dokumen)) {
            $reason = __('domain.maternity_is_covered_up_to_the_child_number_value_you_already_have_value_registered_children_5db5a1', ['arg1' => $detail->max_anak, 'arg2' => self::anak_sebelum_persalinan($data['keluarga'][(string)$biodata->nik] ?? null, $tgl_dokumen)]);
            return null;
        }

        // baris per orang: pasien keluarga harus punya saldo sendiri, tidak memakai saldo karyawan
        if ($detail->mode_sharing === 'per_person' && !empty($id_keluarga) && !$saldo_klaim->contains('id_keluarga', (int)$id_keluarga)) {
            $reason = __('domain.medical_balance_has_not_been_generated_for_this_family_member_94e089');
            return null;
        }

        $kode_expense = array_map(fn($item) => $item['kode_expense'] ?? $item['id_expense'] ?? '', $items);
        if (!self::cek_expense($detail, $kode_expense, $reason)) {
            return null;
        }

        if (!self::cek_frekuensi($detail, $saldo_klaim->first(), (string)$biodata->nik, $kode_medical, $id_keluarga, $tgl_dokumen, $reason)) {
            return null;
        }

        $total_klaim = self::hitung_klaim($detail, $items, $hari, $reason);
        if ($total_klaim === null) {
            return null;
        }

        // Rawat inap: kamar di atas batas_biaya_kamar baris template, klaim dikali batas / biaya kamar (sebelum dibatasi sisa saldo)
        $total_klaim = self::prorate_kamar($total_klaim, (float)($detail->batas_biaya_kamar ?? 0), $biaya_kamar);

        $sisa_plafon = $saldo_klaim->sum(fn($saldo) => $saldo->amount - $saldo->used);
        if ($sisa_plafon <= 0) {
            $reason = __('domain.there_is_rp_0_left_for_claim_76ba98');
            return null;
        }

        // Golden ticket: nobody reviews the claim, so one above the remaining balance is refused instead of capped
        if ($refuse_over_plafon && $total_klaim > $sisa_plafon) {
            $reason = __('domain.claim_is_more_than_the_remaining_medical_balance_7be7d0');
            return null;
        }

        return (int)round(min($total_klaim, $sisa_plafon));
    }

    /**
     * Batas biaya kamar per hari (prorate rawat inap) dari baris template saldo [saldo_klaim]: batas_biaya_kamar, 0 bila kosong
     * atau saldo lama. Per template, jadi karyawan dengan template berbeda bisa punya batas berbeda. Sama dengan api-hris.
     */
    public static function plafon_kamar(Collection $saldo_klaim): float
    {
        $id = $saldo_klaim->pluck('id_template_medical_detail')->filter()->first();

        return isset($id) ? (float)(self::where('id', $id)->value('batas_biaya_kamar') ?? 0) : 0;
    }

    /** Klaim setelah prorate kamar: biaya kamar per hari di atas [plafon_kamar] → [total] × hak / biaya. Di bawah hak tidak berubah. */
    public static function prorate_kamar(float $total, float $plafon_kamar, $biaya_kamar): float
    {
        $biaya = (float)($biaya_kamar ?? 0);

        return $plafon_kamar > 0 && $biaya > $plafon_kamar ? $total * $plafon_kamar / $biaya : $total;
    }
}
