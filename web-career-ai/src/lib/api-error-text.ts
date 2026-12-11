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
