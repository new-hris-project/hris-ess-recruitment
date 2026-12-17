import type { PortalMasters, ProfileList } from "@/lib/portal-types";
import { ageOk } from "@/lib/schemas";

/**
 * Isian form lamaran, mengikuti field API (PUT /portal/detail dan daftar /portal/families|trainings|job-experiences|references).
 * Label ada di kamus (t.portal.form.fields[key]).
 */
/** month = bulan `YYYY-MM` (tidak boleh lewat bulan ini). */
/** choice = pilihan tetap ([options], label di kamus t.portal.form.choices[key]), tampil sebagai tombol seperti ya/tidak. */
export type FieldType = "text" | "textarea" | "date" | "month" | "number" | "year" | "money" | "yesno" | "select" | "search" | "choice";

/** Master yang dimuat per nilai induknya: kota per provinsi, kecamatan per kota. */
export type DependentList = { list: "kota"; param: "provinsi" } | { list: "kecamatan"; param: "kota" };

export type FormField = {
  key: string;
  type: FieldType;
  /** Nilai pilihan tetap (type choice), label di kamus t.portal.form.choices[key][nilai]. */
  options?: string[];
  /** Pilihan dari GET /portal/masters (type select). */
  master?: keyof Omit<PortalMasters, "cnb_komponen">;
  /** Daftar yang dicari (type search): GET /portal/masters/kota|institusi. */
  search?: "kota" | "institusi";
  /**
   * Pilihan (type select) dari daftar master yang bergantung pada isian lain: GET /portal/masters/{list}?{param}=<nilai isian
   * [key]>, semua baris sekaligus. Selama isian [key] kosong, pilihan ini nonaktif.
   */
  dependsOn?: { key: string } & DependentList;
  /** Isian yang dikosongkan saat nilai isian ini diubah (mis. ganti provinsi → kota dikosongkan). */
  clears?: string[];
  /**
   * Kelompok isian (kunci t.portal.form.groups), mis. alamat saat ini / KTP: judulnya tampil sebelum isian pertama kelompok.
   * Di tampilan baca saja kelompok tampil sebagai satu baris dari `<kunci isian pertama>_lengkap` API bila ada.
   */
  group?: string;
  /**
   * Isian teks "Lainnya" (API `*_lainnya`) bila nilainya tidak ada di master: kandidat memilih "Pakai …" / "Lainnya" lalu
   * nilainya tersimpan sebagai teks, kodenya kosong. HR memilih kode master untuk teks itu sebelum transfer ke HRIS.
   */
  other?: string;
  /** Wajib (sama dengan template Application Form; dicek sebelum form dikirim). */
  required?: boolean;
  /** Tampil hanya bila isian lain bernilai true (pertanyaan ya/tidak). */
  showWhen?: string;
  /** Tampil hanya bila isian baris ini memenuhi syarat (mis. tergantung hubungan keluarga). */
  visibleWhen?: (values: Record<string, string>) => boolean;
  /** Wajib hanya bila isian baris ini memenuhi syarat. */
  requiredWhen?: (values: Record<string, string>) => boolean;
  /** Nilai awal saat menambah baris (mis. "1" untuk ya); di bagian data diri dipakai bila nilai tersimpan masih kosong. */
  initial?: string;
  wide?: boolean;
  max?: number;
  /** Format yang dicek sebelum disimpan (QA B32, sama dengan API App\\Support\\ContactFormat): nomor HP, atau NIK KTP 16 digit untuk WNI. */
  format?: "phone" | "ktp" | "age";
};

// Aturan keluarga api-portal-recruitment (TrnCandidateFamilyModel): jenis kelamin ayah/ibu/suami/istri dan status nikah
// suami/istri diisi API; status nikah wajib untuk hubungan yang diambil HRIS tanpa status bawaan (ayah, ibu, anak).
const RELATION_WITH_GENDER = ["HB01", "HB02", "HB03", "HB04"];
const RELATION_WITH_STATUS = ["HB03", "HB04"];
const RELATION_NEEDS_STATUS = ["HB01", "HB02", "HB05"];
const relationNeedsGender = (v: Record<string, string>) => !!v.kode_hubungan && !RELATION_WITH_GENDER.includes(v.kode_hubungan);

/** Negara Indonesia di master negara: kota & provinsi dipilih dari master, di luar Indonesia diketik. */
export const INDONESIA = "INA";

/**
 * Isian satu alamat (saat ini / KTP), urutannya mengikuti tata letak form (UAT 2026-12-02: dari besar ke kecil): Alamat, lalu
 * Negara | Provinsi, Kota/Kabupaten | Kecamatan, Kode pos. Indonesia: provinsi, kota & kecamatan dipilih berjenjang
 * (provinsi → kota → kecamatan) dan wajib, hanya alamat & kode pos diketik. Negara lain: semuanya diketik, hanya alamat yang
 * wajib. Sama dengan cek API saat kirim. Negara kosong (data lama) dianggap Indonesia, dan isiannya diawali INA.
 * [shown] = syarat kelompok ini tampil.
 */
function addressFields(kind: "saat_ini" | "ktp", shown: (v: Record<string, string>) => boolean = () => true): FormField[] {
  const negara = `kode_negara_${kind}`;
  const isIna = (v: Record<string, string>) => (v[negara] ?? "") === "" || v[negara] === INDONESIA;
  const inIna = (v: Record<string, string>) => shown(v) && isIna(v);
  const abroad = (v: Record<string, string>) => shown(v) && !isIna(v);
  const fields: FormField[] = [
    { key: `alamat_${kind}`, type: "textarea", wide: true, max: 1000, required: true, visibleWhen: shown },
    {
      key: negara,
      type: "select",
      master: "negara",
      initial: INDONESIA,
      clears: [
        `kode_provinsi_${kind}`,
        `kode_kota_${kind}`,
        `kode_kecamatan_${kind}`,
        `provinsi_${kind}_lainnya`,
        `kota_${kind}_lainnya`,
        `kecamatan_${kind}_lainnya`,
      ],
      required: true,
      visibleWhen: shown,
    },
    {
      key: `kode_provinsi_${kind}`,
      type: "select",
      master: "provinsi",
      clears: [`kode_kota_${kind}`, `kode_kecamatan_${kind}`, `kecamatan_${kind}_lainnya`],
      required: true,
      visibleWhen: inIna,
    },
    { key: `provinsi_${kind}_lainnya`, type: "text", max: 100, visibleWhen: abroad },
    {
      key: `kode_kota_${kind}`,
      type: "select",
      dependsOn: { key: `kode_provinsi_${kind}`, list: "kota", param: "provinsi" },
      clears: [`kode_kecamatan_${kind}`, `kecamatan_${kind}_lainnya`],
      required: true,
      visibleWhen: inIna,
    },
    { key: `kota_${kind}_lainnya`, type: "text", max: 100, visibleWhen: abroad },
    {
      key: `kode_kecamatan_${kind}`,
      type: "select",
      dependsOn: { key: `kode_kota_${kind}`, list: "kecamatan", param: "kota" },
      required: true,
      visibleWhen: inIna,
    },
    { key: `kecamatan_${kind}_lainnya`, type: "text", max: 100, visibleWhen: abroad },
    { key: `kode_pos_${kind}`, type: "text", max: 10, visibleWhen: shown },
  ];
  return fields.map((f) => ({ ...f, group: kind }));
}

export type DetailSection = { key: "general" | "education" | "others" | "emergency"; fields: FormField[] };

export const DETAIL_SECTIONS: DetailSection[] = [
  {
    key: "general",
    fields: [
      { key: "jenis_kelamin", type: "select", master: "jenis_kelamin", required: true },
      { key: "kewarganegaraan", type: "select", master: "negara", required: true },
      { key: "tempat_lahir", type: "search", search: "kota", other: "tempat_lahir_lainnya", required: true },
      { key: "tanggal_lahir", type: "date", required: true, format: "age" },
      { key: "kode_status_pernikahan", type: "select", master: "status_pernikahan", required: true },
      { key: "kode_agama", type: "select", master: "agama", required: true },
      { key: "no_identitas", type: "text", max: 30, required: true, format: "ktp" },
      { key: "media_sosial", type: "text", max: 255 },
      { key: "tinggi_badan", type: "number" },
      { key: "berat_badan", type: "number" },
      ...addressFields("saat_ini"),
      // API: pertanyaan KTP wajib dijawab (HRIS), alamat KTP wajib bila tidak sama
      { key: "alamat_ktp_sama", type: "yesno", wide: true, required: true },
      ...addressFields("ktp", (v) => v.alamat_ktp_sama === "0"),
    ],
  },
  {
    key: "education",
    fields: [
      { key: "jenjang", type: "select", master: "jenjang", required: true },
      { key: "kode_institusi_pendidikan", type: "search", search: "institusi", other: "institusi_pendidikan_lainnya", required: true },
      { key: "fakultas", type: "text", max: 150 },
      { key: "pendidikan_tertinggi", type: "yesno" },
      // API (hrisProfileMissing): jurusan dan tahun masuk / lulus wajib sebelum form dikirim (HRIS butuh)
      { key: "kode_jurusan_pendidikan", type: "select", master: "jurusan", other: "jurusan_pendidikan_lainnya", required: true },
      { key: "ipk", type: "number" },
      { key: "tahun_mulai", type: "year", required: true },
      { key: "tahun_selesai", type: "year", required: true },
    ],
  },
  {
    key: "others",
    fields: [
      { key: "pernah_melamar", type: "yesno", wide: true, required: true },
      { key: "keterangan_pernah_melamar", type: "text", required: true, showWhen: "pernah_melamar", wide: true, max: 255 },
      { key: "punya_usaha_sampingan", type: "yesno", wide: true, required: true },
      // usaha / aktivitas bisnis di luar pekerjaan (termasuk lahan, perkebunan): bila Ya, rinciannya wajib (API CandidateDetailRequest)
      { key: "jenis_usaha", type: "text", required: true, showWhen: "punya_usaha_sampingan", wide: true, max: 150 },
      { key: "lokasi_usaha", type: "text", required: true, showWhen: "punya_usaha_sampingan", wide: true, max: 255 },
      // teks bebas dengan satuannya; placeholder mengingatkan satuan (Ha / m² / unit)
      { key: "skala_usaha", type: "text", required: true, showWhen: "punya_usaha_sampingan", wide: true, max: 100 },
      { key: "peran_usaha", type: "choice", options: ["pemilik", "pengelola", "mitra", "lainnya"], required: true, showWhen: "punya_usaha_sampingan", wide: true },
      {
        key: "peran_usaha_lainnya",
        type: "text",
        max: 100,
        wide: true,
        visibleWhen: (v) => v.punya_usaha_sampingan === "1" && v.peran_usaha === "lainnya",
        requiredWhen: (v) => v.punya_usaha_sampingan === "1" && v.peran_usaha === "lainnya",
      },
      { key: "punya_kerabat_di_perusahaan", type: "yesno", wide: true, required: true },
      { key: "nama_kerabat", type: "text", required: true, showWhen: "punya_kerabat_di_perusahaan", max: 100 },
      { key: "kode_hubungan_kerabat", type: "select", master: "hubungan", required: true, showWhen: "punya_kerabat_di_perusahaan" },
    ],
  },
  {
    key: "emergency",
    fields: [
      { key: "darurat_nama", type: "text", max: 100, required: true },
      // HRIS menerima Ayah / Ibu / Suami / Istri / Anak untuk kontak darurat (API menolak hubungan lain)
      { key: "darurat_kode_hubungan", type: "select", master: "hubungan_darurat", required: true },
      { key: "darurat_no_hp", type: "text", max: 20, required: true, format: "phone" },
      { key: "darurat_alamat", type: "textarea", max: 255, wide: true },
    ],
  },
];

export const LIST_FIELDS: Record<ProfileList, FormField[]> = {
  families: [
    { key: "nama", type: "text", required: true, max: 100 },
    // keluarga saja: tanpa Teman, Atasan, Rekan kerja
    { key: "kode_hubungan", type: "select", master: "hubungan_keluarga", required: true },
    { key: "jenis_kelamin", type: "select", master: "jenis_kelamin", visibleWhen: relationNeedsGender, requiredWhen: relationNeedsGender },
    {
      key: "kode_status_pernikahan",
      type: "select",
      master: "status_pernikahan",
      visibleWhen: (v) => !!v.kode_hubungan && !RELATION_WITH_STATUS.includes(v.kode_hubungan),
      requiredWhen: (v) => RELATION_NEEDS_STATUS.includes(v.kode_hubungan),
    },
    // API (hrisProfileMissing): tanggal lahir anggota keluarga wajib (HRIS butuh)
    { key: "tanggal_lahir", type: "date", required: true },
    { key: "masih_hidup", type: "yesno", initial: "1" },
    { key: "pekerjaan", type: "text", max: 100 },
  ],
  trainings: [
    { key: "subjek", type: "text", required: true, max: 150 },
    { key: "penyelenggara", type: "text", max: 150 },
    { key: "durasi", type: "text", max: 50 },
    { key: "periode", type: "text", max: 50 },
  ],
  experiences: [
    { key: "nama_perusahaan", type: "text", required: true, max: 150 },
    // API: bulan mulai & jabatan wajib (HRIS butuh keduanya); bulan selesai kosong = masih bekerja
    { key: "tanggal_mulai", type: "month", required: true },
    { key: "tanggal_selesai", type: "month" },
    { key: "lokasi_kerja", type: "text", max: 150 },
    { key: "posisi_terakhir", type: "text", required: true, max: 100 },
    { key: "posisi_dalam_struktur", type: "text", max: 150, wide: true },
    { key: "tanggung_jawab", type: "textarea", max: 5000, wide: true },
    { key: "alasan_keluar", type: "text", max: 255, wide: true },
  ],
  references: [
    { key: "nama", type: "text", required: true, max: 100 },
    { key: "kode_hubungan", type: "select", master: "hubungan" },
    { key: "no_hp", type: "text", max: 20, required: true, format: "phone" },
    { key: "perusahaan", type: "text", max: 150 },
  ],
};

export const LISTS: ProfileList[] = ["families", "trainings", "experiences", "references"];

/**
 * Label isian yang masih kurang: `tahun_mulai`, `families.tanggal_lahir` (dari form), atau `families.140.tanggal_lahir` /
 * `job_experiences.12.posisi_terakhir` (data.missing API saat kirim form). Isian daftar diberi nama daftarnya.
 */
/** Isian bagian alamat saat ini / KTP (bukan pertanyaan `alamat_ktp_sama`): grup 1 = jenis alamatnya. */
const ADDRESS_PART = /^(?:alamat|kode_kecamatan|kecamatan|kode_kota|kota|kode_provinsi|provinsi|kode_pos|kode_negara)_(saat_ini|ktp)(?:_lainnya)?$/;

export function missingFieldLabel(fm: { fields: Record<string, string>; sections: Record<string, string>; groups: Record<string, string> }, key: string): string {
  const parts = key.split(".");
  const field = parts[parts.length - 1];
  const label = fm.fields[field] ?? field;
  if (parts.length === 1) {
    // "Hubungan" / "Nama" saja membingungkan: isian kontak darurat diberi nama bagiannya
    if (field.startsWith("darurat_")) return `${fm.sections.emergency ?? "emergency"}: ${label}`;
    // isian alamat ("Alamat", "Negara", ...) diberi nama alamatnya: saat ini atau KTP
    const address = ADDRESS_PART.exec(field)?.[1];
    if (address) return field.startsWith("alamat_") ? (fm.groups[address] ?? label) : `${fm.groups[address] ?? address}: ${label}`;
    return label;
  }
  const list = parts[0] === "job_experiences" ? "experiences" : parts[0];
  return `${fm.sections[list] ?? list}: ${label}`;
}

/** Nomor HP: 8–15 digit, boleh diawali +; NIK KTP: 16 digit. Spasi, titik, tanda hubung (dan kurung untuk HP) diabaikan. */
const isPhone = (v: string) => /^\+?\d{8,15}$/.test(v.replace(/[\s().-]/g, ""));
const isKtp = (v: string) => /^\d{16}$/.test(v.replace(/[\s.-]/g, ""));

/**
 * Isian berformat yang salah (QA B32): kunci isian → "phone" | "ktp". Kosong tidak dicek (wajibnya dicek terpisah); NIK hanya
 * untuk WNI (kewarganegaraan INA, dari isian yang sama atau `negara` yang tersimpan).
 */
export function formatProblems(fields: FormField[], values: Record<string, string>, negara?: string | null): Record<string, "phone" | "ktp" | "age"> {
  const out: Record<string, "phone" | "ktp" | "age"> = {};
  const country = values.kewarganegaraan ?? negara ?? "";
  for (const f of fields) {
    const v = (values[f.key] ?? "").trim();
    if (!f.format || !v) continue;
    if (f.format === "phone" && !isPhone(v)) out[f.key] = "phone";
    if (f.format === "ktp" && country === INDONESIA && !isKtp(v)) out[f.key] = "ktp";
    if (f.format === "age" && !ageOk(v)) out[f.key] = "age";
  }
  return out;
}
