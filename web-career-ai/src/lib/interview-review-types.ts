/** Persetujuan form penilaian interview user (link tanpa login): api-portal-recruitment `/interview-review/{token}`. */

import type { InterviewFormCriterion, InterviewRecommendation } from "./interview-form-types";

/**
 * waiting = form user belum dikirim / sedang diperbaiki; pending = menunggu keputusan; approved = disetujui; rejected = ditolak,
 * menunggu diperbaiki; expired = lewat batas waktu; closed = sesi dipindah / selesai.
 */
export type InterviewReviewState = "waiting" | "pending" | "approved" | "rejected" | "expired" | "closed";

export type InterviewReviewStatus = {
  state: InterviewReviewState;
  submitted_at: string | null;
  reviewed_at: string | null;
  review_alasan: string | null;
  expires_at: string | null;
};

export type InterviewReviewData = InterviewReviewStatus & {
  kandidat: string | null;
  posisi: string | null;
  waktu_mulai: string | null;
  waktu_selesai: string | null;
  lokasi: string | null;
  link: string | null;
  penyetuju: { nik: string; nama: string | null };
  interviewer: { nik: string; nama: string | null } | null;
  skor_min: number | null;
  skor_max: number | null;
  panduan_skor: { skor: number; label: string; deskripsi?: string | null }[];
  batas_lanjut: number | null;
  batas_pertimbangkan: number | null;
  /** Catatan rekomendasi minimal sekian karakter bila rekomendasi berbeda dari saran skor. */
  min_karakter_catatan: number;
  /** Catatan evaluasi setiap kriteria wajib, minimal sekian karakter (30). */
  min_catatan_kriteria: number;
  /** Penyetuju boleh mengubah penilaian sebelum memutuskan (selama `pending`). */
  can_edit: boolean;
  rata_rata: number | null;
  kriteria: InterviewFormCriterion[];
  rekomendasi: InterviewRecommendation | null;
  catatan_rekomendasi: string | null;
};
