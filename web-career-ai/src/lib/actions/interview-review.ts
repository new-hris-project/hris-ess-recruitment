"use server";

import { apiErrorText } from "../api-error-text";
import { apiCall } from "../api/portal-client";
import { validToken } from "../services/interview-form";
import type { InterviewFormResult } from "./interview-form";
import type { InterviewFormSubmission } from "../interview-form-types";
import type { InterviewReviewData, InterviewReviewState } from "../interview-review-types";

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

const notFound = { ok: false as const, error: "Link tidak ditemukan atau sudah tidak berlaku." };

/** Verifikasi NIK penyetuju lalu ambil form user yang dikirim (hanya baca). */
export async function openInterviewReview(token: string, nik: string): Promise<InterviewFormResult<InterviewReviewData>> {
  if (!validToken(token)) return notFound;
  if (!nik.trim()) return { ok: false, error: "Masukkan NIK Anda.", fieldErrors: { nik: "Masukkan NIK Anda." } };
  const res = await apiCall<InterviewReviewData>("portal", `/interview-review/${token}/open`, { json: { nik: nik.trim() } });
  return res.ok ? { ok: true, data: res.data } : failure(res);
}

/** Simpan perubahan penyetuju atas penilaian user (validasi sama dengan kiriman pengisi); form tetap menunggu keputusan. */
export async function saveInterviewReview(
  token: string,
  nik: string,
  form: InterviewFormSubmission,
): Promise<InterviewFormResult<{ state: InterviewReviewState }>> {
  if (!validToken(token)) return notFound;
  const res = await apiCall<{ state: InterviewReviewState }>("portal", `/interview-review/${token}/save`, {
    json: { nik: nik.trim(), ...form },
  });
  return res.ok ? { ok: true, data: res.data } : failure(res);
}

/** Setujui form user. */
export async function approveInterviewReview(
  token: string,
  nik: string,
): Promise<InterviewFormResult<{ state: InterviewReviewState; reviewed_at: string | null }>> {
  if (!validToken(token)) return notFound;
  const res = await apiCall<{ state: InterviewReviewState; reviewed_at: string | null }>("portal", `/interview-review/${token}/approve`, {
    json: { nik: nik.trim() },
  });
  return res.ok ? { ok: true, data: res.data } : failure(res);
}

/** Tolak form user dengan alasan (wajib). */
export async function rejectInterviewReview(
  token: string,
  nik: string,
  alasan: string,
): Promise<InterviewFormResult<{ state: InterviewReviewState; reviewed_at: string | null }>> {
  if (!validToken(token)) return notFound;
  if (!alasan.trim()) return { ok: false, error: "Alasan penolakan wajib diisi.", fieldErrors: { alasan: "Alasan penolakan wajib diisi." } };
  const res = await apiCall<{ state: InterviewReviewState; reviewed_at: string | null }>("portal", `/interview-review/${token}/reject`, {
    json: { nik: nik.trim(), alasan: alasan.trim() },
  });
  return res.ok ? { ok: true, data: res.data } : failure(res);
}
