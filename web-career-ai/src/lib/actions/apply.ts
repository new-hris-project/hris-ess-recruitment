"use server";

import { updateTag } from "next/cache";
import { redirect } from "next/navigation";
import { submitGuestApplication } from "../services/apply";
import { searchPositions, SOURCE_INFO_TAG, type Position } from "../services/masters";
import { getJobById } from "../services/jobs";
import { buildApplySchema, type ApplyValues } from "../schemas";
import { MAX_UPLOAD_BYTES } from "../uploads";
import { getI18n } from "@/i18n/server";

/** `field`: isian yang ditolak API, pesannya ditampilkan di bawah isian itu. */
export type ActionState = { error?: string; ok?: boolean; field?: "sourceInfo" } | undefined;

/**
 * Lamaran tamu (Web A) — tanpa login. `form` berisi `values` (JSON isian form) dan `cv` (File PDF), karena file hanya bisa
 * dikirim ke server action lewat FormData. `website` = honeypot untuk bot.
 */
export async function submitApplicationAction(jobId: string, form: FormData, website?: string): Promise<ActionState> {
  const { t } = await getI18n();
  const job = await getJobById(jobId);
  if (!job) return { error: t.errors.jobClosed };
  if (website) redirect(`/jobs/${job.slug}/apply/sent`);

  let values: ApplyValues;
  try {
    values = JSON.parse(String(form.get("values")));
  } catch {
    return { error: t.errors.invalidData };
  }
  const parsed = buildApplySchema(t.validation).safeParse(values);
  if (!parsed.success) return { error: parsed.error.issues[0]?.message ?? t.errors.incomplete };
  const cv = form.get("cv");
  if (!(cv instanceof File) || cv.type !== "application/pdf" || cv.size > MAX_UPLOAD_BYTES) return { error: t.validation.cvRequired };
  const { consent: _consent, cvFile: _file, yearsOfExperience, ...profile } = parsed.data;

  const res = await submitGuestApplication(
    job,
    {
      ...profile,
      yearsOfExperience: profile.freshGraduate ? 0 : Number(yearsOfExperience),
      positionCode: profile.positionCode,
      positionExperience: profile.positionCode ? "" : profile.positionExperience,
      lastCompany: profile.freshGraduate ? "" : profile.lastCompany,
    },
    cv,
  );
  if (!res.ok && res.error === "sourceInfoChanged") {
    // daftar Source Info berubah: buang cache-nya supaya halaman memuat pilihan terbaru
    updateTag(SOURCE_INFO_TAG);
    return { error: t.errors.sourceInfoChanged, field: "sourceInfo" };
  }
  if (!res.ok) return { error: t.errors[res.error] };
  redirect(`/jobs/${job.slug}/apply/sent`);
}

/** Isian "Posisi terakhir" di form lamaran: cari posisi (GET /posisi?search=, publik). Minimal 2 huruf. */
export async function searchPositionsAction(search: string): Promise<Position[]> {
  const text = search.trim();
  if (text.length < 2) return [];
  return searchPositions(text.slice(0, 100));
}
