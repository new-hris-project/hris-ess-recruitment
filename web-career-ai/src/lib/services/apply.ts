import "server-only";
import { ENDPOINTS } from "../api/endpoints";
import { hrisSubmit } from "../api/client";
import type { CandidateProfile, Job } from "../types";

/**
 * Lamaran tamu dari Web A — POST /apply di api-portal-recruitment (publik, multipart). Tidak membuat akun: lamaran masuk
 * ke daftar pelamar di HRIS untuk screening. Akun portal (Web B) dibuat HRIS setelah user mengonfirmasi kandidat.
 *
 * Kolom API: Candidate Profile Form (docs/brief/forms/Candidate Profile Form.txt) + tanggal lahir.
 * TODO(api): backend perlu captcha untuk endpoint publik ini (rate limit di sisi server belum ada untuk /apply).
 */
export async function submitGuestApplication(job: Job, profile: CandidateProfile, cv: File) {
  if (job.status !== "OPEN") return { ok: false as const, error: "jobClosed" as const };

  const body = new FormData();
  body.set("kode_talent_request", job.ptkNo);
  body.set("nama_depan", profile.firstName);
  if (profile.lastName) body.set("nama_belakang", profile.lastName);
  body.set("no_hp", profile.phone);
  body.set("email", profile.email);
  body.set("tanggal_lahir", profile.birthDate);
  body.set("kode_domisili", profile.domicile);
  body.set("kode_sumber_kandidat", profile.sourceInfo);
  body.set("is_fresh_graduate", profile.freshGraduate ? "1" : "0");
  body.set("pendidikan_terakhir", profile.lastEducation);
  body.set("tahun_pengalaman", String(profile.yearsOfExperience));
  // posisi terakhir: kode dari GET /posisi (nama diisi API), atau teks "Lainnya" bila tidak ada di daftar
  if (profile.positionCode) body.set("kode_posisi", profile.positionCode);
  else if (profile.positionExperience) body.set("posisi_pengalaman", profile.positionExperience);
  if (profile.lastCompany) body.set("perusahaan_terakhir", profile.lastCompany);
  body.set("cv", cv, cv.name);

  const res = await hrisSubmit(ENDPOINTS.applications.submit, body);
  if (res.status === 200) return { ok: true as const };
  // 409: email ini sudah melamar PTK yang sama, atau email di-blacklist (API sengaja memakai satu pesan yang sama)
  if (res.status === 409) return { ok: false as const, error: "alreadyApplied" as const };
  const fields = Object.keys(((res.json as { data?: Record<string, unknown> } | null)?.data) ?? {});
  if (res.status === 400 && fields.includes("kode_talent_request")) return { ok: false as const, error: "jobClosed" as const };
  // Source Info sudah tidak ditawarkan (daftar berubah saat form terbuka): pilihan dimuat ulang, kandidat memilih lagi
  if (res.status === 400 && fields.includes("kode_sumber_kandidat")) return { ok: false as const, error: "sourceInfoChanged" as const };
  if (res.status === 400) return { ok: false as const, error: "invalidData" as const, fields };
  throw new Error(`POST /apply → HTTP ${res.status}`);
}
