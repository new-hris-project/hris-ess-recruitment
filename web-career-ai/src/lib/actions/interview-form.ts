"use server";

import { apiErrorText } from "../api-error-text";
import { apiCall } from "../api/portal-client";
import { validToken } from "../services/interview-form";
import type { InterviewFormData, InterviewFormState, InterviewFormSubmission } from "../interview-form-types";

/** Pesan dari API (422 / 409 / 404) atau error umum; fieldErrors = error per isian. */
export type InterviewFormResult<T> = { ok: true; data: T } | { ok: false; error: string; fieldErrors?: Record<string, string> };

function failure(res: { status: number; message?: string; body: unknown }): { ok: false; error: string; fieldErrors?: Record<string, string> } {
  const data = (res.body as { data?: unknown } | null)?.data;
  const fieldErrors =
    data && typeof data === "object" && !Array.isArray(data)
      ? Object.fromEntries(Object.entries(data as Record<string, unknown>).map(([k, v]) => [k, Array.isArray(v) ? String(v[0]) : String(v)]))
      : undefined;
  return {
    ok: false,
    error: (res.message && apiErrorText(res.message, "id")) ?? (res.status === 429 ? "Terlalu banyak percobaan. Coba lagi dalam satu menit." : "Terjadi kesalahan. Coba lagi."),
    fieldErrors,
  };
}

/** Verifikasi NIK lalu ambil isi form. */
export async function openInterviewForm(token: string, nik: string): Promise<InterviewFormResult<InterviewFormData>> {
  if (!validToken(token)) return { ok: false, error: "Link tidak ditemukan atau sudah tidak berlaku." };
  if (!nik.trim()) return { ok: false, error: "Masukkan NIK Anda.", fieldErrors: { nik: "Masukkan NIK Anda." } };
  const res = await apiCall<InterviewFormData>("portal", `/interview-form/${token}/open`, { json: { nik: nik.trim() } });
  return res.ok ? { ok: true, data: res.data } : failure(res);
}

/** Kirim form (final). */
export async function submitInterviewForm(
  token: string,
  nik: string,
  form: InterviewFormSubmission,
): Promise<InterviewFormResult<{ state: InterviewFormState; submitted_at: string | null }>> {
  if (!validToken(token)) return { ok: false, error: "Link tidak ditemukan atau sudah tidak berlaku." };
  const res = await apiCall<{ state: InterviewFormState; submitted_at: string | null }>("portal", `/interview-form/${token}/submit`, {
    json: { nik: nik.trim(), ...form },
  });
  return res.ok ? { ok: true, data: res.data } : failure(res);
}
