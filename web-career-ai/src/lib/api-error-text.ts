import type { Locale } from "@/i18n/config";

/**
 * Pesan validasi API portal (Laravel, selalu bahasa Inggris, mis. "The ipk field must not be greater than 4.") dalam
 * bahasa portal. Label isian sudah tampil di atas pesan, jadi terjemahan cukup aturannya ("Maksimal 4"). Pesan yang
 * tidak dikenali dikembalikan apa adanya.
 */
const DAYS: Record<string, string> = { today: "hari ini", tomorrow: "besok", yesterday: "kemarin" };
const day = (v: string) => DAYS[v.trim().toLowerCase()] ?? v;

const RULES_ID: [RegExp, (m: RegExpMatchArray) => string][] = [
  [/field is required/i, () => "Wajib diisi"],
  // DocumentData (dokumen administrasi): aturan khusus portal
  [/For a WNI the NPWP is the 16-digit NIK/i, () => "WNI: NPWP adalah NIK di KTP (16 digit)"],
  [/Pick a value from the list/i, () => "Pilih dari daftar"],
  // pesan khusus portal (Request dan Controller api-portal-recruitment)
  [/end month cannot be before the start month/i, () => "Bulan selesai tidak boleh sebelum bulan mulai"],
  [/end month cannot be in the future/i, () => "Bulan selesai tidak boleh di masa depan"],
  [/start month cannot be in the future/i, () => "Bulan mulai tidak boleh di masa depan"],
  [/candidate must be at least (\d+) years old/i, (m) => `Usia minimal ${m[1]} tahun`],
  [/KTP number \(NIK\) must be 16 digits/i, () => "Nomor KTP (NIK) harus 16 digit"],
  [/KTP address is required/i, () => "Alamat KTP wajib diisi bila berbeda dengan alamat saat ini"],
  [/kecamatan is not in the chosen city/i, () => "Kecamatan tidak sesuai dengan kota yang dipilih"],
  [/city is not in the chosen province/i, () => "Kota tidak sesuai dengan provinsi yang dipilih"],
  [/province is not in the chosen country/i, () => "Provinsi tidak sesuai dengan negara yang dipilih"],
  [/Pick the city of the kecamatan/i, () => "Pilih kota dari kecamatan ini"],
  [/Pick the province of the city/i, () => "Pilih provinsi dari kota ini"],
  [/(start month|job title|gender|marital status) is required/i, () => "Wajib diisi"],
  [/join date cannot be before today/i, () => "Tanggal bergabung tidak boleh sebelum hari ini"],
  [/Give this line a name/i, () => "Isi nama baris ini"],
  [/document may not be larger than 5 MB/i, () => "Ukuran file maksimal 5 MB"],
  [/document must be a PDF, JPG or PNG/i, () => "File harus PDF, JPG, atau PNG"],
  [/already been approved/i, () => "Dokumen ini sudah disetujui"],
  [/can no longer be (changed|uploaded)/i, () => "Dokumen ini tidak bisa diubah lagi"],
  [/deadline for this test has passed/i, () => "Batas waktu tes ini sudah lewat"],
  [/test can no longer be answered/i, () => "Tes ini tidak bisa dijawab lagi"],
  [/offer letter can no longer be signed/i, () => "Offering letter ini tidak bisa ditandatangani lagi"],
  [/signed letter has already been accepted/i, () => "Surat bertanda tangan sudah diterima HR"],
  [/There is no offer letter/i, () => "Belum ada offering letter"],
  [/Upload the document first/i, () => "Unggah dokumennya dulu"],
  [/is not open yet/i, () => "Bagian ini belum dibuka"],
  [/is not part of your process/i, () => "Bagian ini tidak ada di proses lamaranmu"],
  [/already been submitted/i, () => "Form sudah dikirim"],
  [/only be submitted again after HR sends it back/i, () => "Form hanya bisa dikirim lagi setelah dikembalikan HR"],
  [/Your process is over/i, () => "Proses lamaranmu sudah selesai, form tidak bisa diubah lagi"],
  [/marital status is Belum Nikah but your family data/i, () => "Status pernikahanmu Belum Nikah, tetapi data keluarga berisi suami atau istri. Perbaiki salah satunya dulu"],
  [/C&B form is incomplete/i, () => "Form C&B belum lengkap"],
  [/complete your details before submitting|fill in your details before submitting/i, () => "Lengkapi isianmu dulu sebelum mengirim"],
  // ContactFormat (QA B32): nomor HP dan NIK KTP
  [/must be a phone number/i, () => "Nomor HP 8–15 digit, boleh diawali +"],
  [/data of this document is required/i, () => "Data dokumen wajib diisi"],
  [/must not be greater than ([\d.,]+) characters/i, (m) => `Maksimal ${m[1]} karakter`],
  [/must not be greater than ([\d.,]+) kilobytes/i, (m) => `Ukuran maksimal ${m[1]} KB`],
  [/must not be greater than ([^.]+(?:\.\d+)?)\.?$/i, (m) => `Maksimal ${m[1]}`],
  [/must be at least ([\d.,]+) characters/i, (m) => `Minimal ${m[1]} karakter`],
  [/must be at least ([^.]+(?:\.\d+)?)\.?$/i, (m) => `Minimal ${m[1]}`],
  [/must be greater than or equal to ([^.]+(?:\.\d+)?)\.?$/i, (m) => `Minimal ${m[1]}`],
  [/must be less than or equal to ([^.]+(?:\.\d+)?)\.?$/i, (m) => `Maksimal ${m[1]}`],
  [/must be (\d+) digits/i, (m) => `Harus ${m[1]} digit`],
  [/must be between ([\d.]+) and ([\d.]+) digits/i, (m) => `Harus ${m[1]}–${m[2]} digit`],
  [/must be between ([\d.]+) and ([\d.]+)/i, (m) => `Harus antara ${m[1]} dan ${m[2]}`],
  [/must be an integer/i, () => "Isi bilangan bulat"],
  [/must be a number|must be numeric/i, () => "Isi angka saja"],
  [/must be a valid email/i, () => "Email tidak valid"],
  [/is not a valid date|must be a valid date/i, () => "Tanggal tidak valid"],
  [/must be a date after or equal to ([^.]+)\.?$/i, (m) => `Tidak boleh sebelum ${day(m[1])}`],
  [/must be a date before or equal to ([^.]+)\.?$/i, (m) => `Tidak boleh setelah ${day(m[1])}`],
  [/must be a date after ([^.]+)\.?$/i, (m) => `Harus setelah ${day(m[1])}`],
  [/must be a date before ([^.]+)\.?$/i, (m) => `Harus sebelum ${day(m[1])}`],
  [/selected .* is invalid/i, () => "Pilihan tidak valid"],
  [/has already been taken/i, () => "Sudah dipakai"],
];

export function apiErrorText(message: string, locale: Locale): string {
  if (locale !== "id") return message;
  for (const [re, to] of RULES_ID) {
    const m = message.match(re);
    if (m) return to(m);
  }
  return message;
}
