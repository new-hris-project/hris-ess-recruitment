/** Form penilaian interview dari sisi user (link tanpa login): api-portal-recruitment `/interview-form/{token}`. */

/**
 * open = bisa diisi; submitted = sudah dikirim (masih bisa diubah selama `can_edit`, yaitu belum disetujui);
 * expired = lewat batas waktu; closed = sesi dipindah / selesai.
 */
export type InterviewFormState = "open" | "submitted" | "expired" | "closed";

export type InterviewFormStatus = {
  state: InterviewFormState;
  submitted_at: string | null;
  expires_at: string | null;
  /** Form yang sudah dikirim masih bisa diubah pengisi (belum disetujui penyetuju). Hanya di `GET /interview-form/{token}`. */
  can_edit?: boolean;
  /** Keputusan penyetuju atas kiriman terakhir. Hanya di `GET /interview-form/{token}`. */
  review_status?: "approved" | "rejected" | null;
};

export type InterviewFormCriterion = {
  id: number;
  header: string | null;
  subheader: string | null;
  deskripsi: string | null;
  /** Boleh tidak diberi skor, mis. "Leadership (apabila memiliki subordinate)" (10-12-2026). */
  opsional?: boolean;
  skor: number | null;
  catatan: string | null;
};

export type InterviewRecommendation = "lanjut" | "pertimbangkan" | "tidak_lanjut";

export type InterviewFormData = InterviewFormStatus & {
  kandidat: string | null;
  posisi: string | null;
  waktu_mulai: string | null;
  waktu_selesai: string | null;
  lokasi: string | null;
  link: string | null;
  interviewer: { nik: string; nama: string | null };
  skor_min: number;
  skor_max: number;
  panduan_skor: { skor: number; label: string; deskripsi?: string | null }[];
  batas_lanjut: number | null;
  batas_pertimbangkan: number | null;
  min_karakter_catatan: number;
  /** Catatan evaluasi setiap kriteria wajib, minimal sekian karakter (30). */
  min_catatan_kriteria: number;
  kriteria: InterviewFormCriterion[];
  rekomendasi: InterviewRecommendation | null;
  catatan_rekomendasi: string | null;
  /** Alasan penyetuju menolak form ini; ada saat form dibuka lagi untuk diperbaiki. */
  review_alasan: string | null;
};

export type InterviewFormSubmission = {
  scores: { id: number; skor: number | null; catatan: string }[];
  rekomendasi: InterviewRecommendation | null;
  catatan_rekomendasi: string | null;
};
