/**
 * Isian data dokumen administrasi (sama dengan App\Support\DocumentData di API). Modul biasa (bukan "use client") supaya
 * halaman server juga bisa membacanya; pembaca OCR-nya di document-ocr.ts.
 */

/** Dokumen yang isiannya diketik kandidat, tanpa dibaca otomatis: format transkrip, akta nikah dan buku tabungan tidak baku. */
export const NO_OCR = new Set(["TRANSKRIP", "AKTA_NIKAH", "REKENING"]);

/** Nama kota untuk dicocokkan dengan master: tanpa awalan "KOTA" / "KAB.", huruf besar-kecil diabaikan. */
export const cityKey = (s: string) =>
  s
    .toUpperCase()
    .replace(/^(KOTA|KAB\.?|KABUPATEN)\s+/, "")
    .replace(/[^A-Z ]/g, "")
    .replace(/\s+/g, " ")
    .trim();

export type DocFieldType =
  | "text"
  | "date"
  | "digits"
  | "gender"
  | "kota"
  | "gpa"
  | "agama"
  | "status_pernikahan"
  | "negara"
  | "bank"
  | "citizenship";
export type DocField = {
  key: string;
  type: DocFieldType;
  required: boolean;
  wide?: boolean;
};

export const DOC_FIELDS: Record<string, DocField[]> = {
  KTP: [
    { key: "nik", type: "digits", required: true },
    { key: "nama", type: "text", required: true },
    { key: "tempat_lahir", type: "kota", required: false },
    { key: "tanggal_lahir", type: "date", required: true },
    { key: "jenis_kelamin", type: "gender", required: true },
    { key: "kode_agama", type: "agama", required: false },
    { key: "alamat", type: "text", required: true, wide: true },
    {
      key: "kode_status_pernikahan",
      type: "status_pernikahan",
      required: false,
    },
    { key: "kewarganegaraan", type: "negara", required: false },
  ],
  KK: [{ key: "no_kk", type: "digits", required: true }],
  // hanya tanggal nikah yang dipakai HRIS (nama pasangan sudah ada di data keluarga profil)
  AKTA_NIKAH: [{ key: "tanggal_nikah", type: "date", required: true }],
  // WNI: filenya KTP dan NPWP = NIK (16 angka); WNA: kartu NPWP. Pilihannya tampil di atas pemilih file, bukan di form data.
  NPWP: [
    { key: "warga_negara", type: "citizenship", required: true },
    { key: "no_npwp", type: "digits", required: true },
  ],
  REKENING: [
    { key: "kode_bank", type: "bank", required: true },
    { key: "nomor_rekening", type: "digits", required: true },
    { key: "atas_nama", type: "text", required: true },
  ],
  BPJS_KES: [{ key: "nomor_kartu", type: "digits", required: true }],
  BPJS_TK: [{ key: "nomor_kpj", type: "digits", required: true }],
  // wajib hanya bila IPK di profil kosong; bila sudah ada, transkrip cukup file-nya (lihat halaman Dokumen)
  TRANSKRIP: [{ key: "ipk", type: "gpa", required: true }],
};
