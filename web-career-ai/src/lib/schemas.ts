import { z } from "zod";
import type { Dict } from "@/i18n/dictionaries";
import { EDUCATION_LEVELS } from "./types";

/**
 * Skema dipakai bersama oleh form (client) dan server action. Dibuat lewat
 * factory supaya pesan error mengikuti bahasa yang dipilih.
 */

type Msg = Dict["validation"];

const ageOf = (iso: string) => (Date.now() - new Date(iso).getTime()) / (365.25 * 86_400_000);
/** Umur pelamar 17 sampai 65 tahun: aturan yang sama di form lamar dan form portal. */
export const ageOk = (iso: string) => ageOf(iso) >= 17 && ageOf(iso) <= 65;

/** Aturan antar isian ikut dicek walau isian lain masih salah, supaya semua kekurangan tampil sekaligus. */
const always = () => true;

export const PHONE_RE = /^(\+62|62|0)8\d{7,12}$/;

/** Candidate Profile Form (diagram Database Candidate) — lamaran tamu di Web A. */
export function buildApplySchema(m: Msg) {
  return z
    .object({
      email: z.email(m.email).trim().toLowerCase(),
      phone: z.string().trim().regex(PHONE_RE, m.phone),
      firstName: z.string().trim().min(2, m.firstName),
      lastName: z.string().trim().max(60, m.maxChars(60)),
      // Kosong → pesan "isi tanggal lahir"; usia hanya dicek kalau tanggal sudah diisi.
      birthDate: z
        .string()
        .min(1, m.birthDate)
        .refine((v) => !v || ageOk(v), m.age),
      /** Kode provinsi dari GET /provinsi. */
      domicile: z.string().trim().min(1, m.domicile),
      /** Kode dari GET /source-info (wajib, tanpa pilihan bawaan). */
      sourceInfo: z.string().trim().min(1, m.sourceInfo),
      freshGraduate: z.boolean(),
      lastEducation: z.enum(EDUCATION_LEVELS, { message: m.level }),
      /** Teks di form, diubah ke angka di server action. */
      yearsOfExperience: z.string().trim().regex(/^\d{1,2}$/, m.numbersOnly),
      /** Posisi terakhir: kode dari GET /posisi, dikirim sebagai kode_posisi. */
      positionCode: z.string().trim(),
      /** Posisi terakhir yang diketik di "Lainnya" (tidak ada di daftar); hanya dipakai bila [positionCode] kosong. */
      positionExperience: z.string().trim().max(100, m.maxChars(100)),
      /** Perusahaan tempat posisi itu (wajib kecuali fresh graduate). */
      lastCompany: z.string().trim().max(150, m.maxChars(150)),
      cvFileName: z.string().min(1, m.cvRequired),
      /** File PDF di client; dikirim ke server action lewat FormData, lalu ke POST /apply. */
      cvFile: z.any().optional(),
      consent: z.literal(true, { message: m.consent }),
    })
    .refine((v) => v.freshGraduate || !!v.positionCode || v.positionExperience.length >= 2, {
      message: m.positionExperience,
      path: ["positionExperience"],
      when: always,
    })
    .refine((v) => v.freshGraduate || v.lastCompany.length >= 2, {
      message: m.lastCompany,
      path: ["lastCompany"],
      when: always,
    })
    // Lama pengalaman tidak mungkin melebihi usia kerja (dihitung sejak umur 15).
    .refine((v) => v.freshGraduate || !v.birthDate || !ageOk(v.birthDate) || !/^\d{1,2}$/.test(v.yearsOfExperience) || Number(v.yearsOfExperience) <= ageOf(v.birthDate) - 15, {
      message: m.yearsTooMany,
      path: ["yearsOfExperience"],
      when: always,
    });
}

export type ApplyValues = z.infer<ReturnType<typeof buildApplySchema>>;

export function buildPasswordSchema(m: Msg) {
  return z
    .object({
      password: z
        .string()
        .min(8, m.passwordMin)
        .regex(/[A-Za-z]/, m.passwordLetter)
        .regex(/\d/, m.passwordNumber),
      confirmPassword: z.string(),
    })
    .refine((v) => v.password === v.confirmPassword, {
      message: m.passwordMatch,
      path: ["confirmPassword"],
    });
}

