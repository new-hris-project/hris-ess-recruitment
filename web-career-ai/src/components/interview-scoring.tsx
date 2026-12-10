"use client";

import { useMemo, type Dispatch, type SetStateAction } from "react";
import { AlertTriangle, Sparkles } from "lucide-react";
import { Textarea } from "@/components/ui";
import { cn } from "@/lib/format";
import type { InterviewFormCriterion, InterviewFormSubmission, InterviewRecommendation } from "@/lib/interview-form-types";

/*
 * Isian penilaian interview user yang dipakai bersama oleh form pengisi (/interview-form/[token]) dan mode
 * "Ubah penilaian" penyetuju (/interview-review/[token]): tombol skor, catatan per kriteria (minimal 30 karakter),
 * rata-rata, dan pilihan rekomendasi dengan saran dari skor.
 */

export const DECISIONS: { key: InterviewRecommendation; label: string; tone: string; ring: string }[] = [
  { key: "lanjut", label: "Sangat Direkomendasikan", tone: "text-ok-dark", ring: "border-ok bg-ok-soft" },
  { key: "pertimbangkan", label: "Dipertimbangkan", tone: "text-warn-dark", ring: "border-warn bg-warn-soft" },
  { key: "tidak_lanjut", label: "Tidak Direkomendasikan", tone: "text-danger-dark", ring: "border-danger bg-danger-soft" },
];

export const num = (v: number) => (Number.isInteger(v) ? String(v) : v.toFixed(2));

/** Panjang teks seperti mb_strlen di API (per karakter, bukan per unit UTF-16), setelah di-trim. */
export const textLength = (s: string | null | undefined) => [...(s ?? "").trim()].length;

/** Warna skor: rendah merah → tinggi hijau (sama dengan form HR di HRIS). */
export function scoreTone(score: number, min: number, max: number) {
  const t = max - min <= 0 ? 1 : (score - min) / (max - min);
  if (t >= 0.75) return { solid: "bg-ok text-white border-ok", text: "text-ok-dark" };
  if (t >= 0.5) return { solid: "bg-teal-700 text-white border-teal-700", text: "text-teal-900" };
  if (t >= 0.25) return { solid: "bg-warn text-white border-warn", text: "text-warn-dark" };
  return { solid: "bg-danger text-white border-danger", text: "text-danger-dark" };
}

export type ScoringConfig = {
  skor_min: number;
  skor_max: number;
  panduan_skor: { skor: number; label: string; deskripsi?: string | null }[];
  batas_lanjut: number | null;
  batas_pertimbangkan: number | null;
  /** Catatan rekomendasi minimal sekian karakter bila rekomendasi berbeda dari saran skor. */
  min_karakter_catatan: number;
  /** Catatan evaluasi setiap kriteria minimal sekian karakter (wajib). */
  min_catatan_kriteria: number;
  kriteria: InterviewFormCriterion[];
};

export type ScoringDraft = {
  scores: Record<number, number | null>;
  notes: Record<number, string>;
  rekomendasi: InterviewRecommendation | null;
  catatan: string;
};

export function draftFrom(kriteria: InterviewFormCriterion[], rekomendasi: InterviewRecommendation | null, catatan: string | null): ScoringDraft {
  return {
    scores: Object.fromEntries(kriteria.map((k) => [k.id, k.skor])),
    notes: Object.fromEntries(kriteria.map((k) => [k.id, k.catatan ?? ""])),
    rekomendasi,
    catatan: catatan ?? "",
  };
}

/** Isi yang dikirim ke API (submit pengisi / save penyetuju). */
export function toSubmission(kriteria: InterviewFormCriterion[], draft: ScoringDraft): InterviewFormSubmission {
  return {
    scores: kriteria.map((k) => ({ id: k.id, skor: draft.scores[k.id] ?? null, catatan: (draft.notes[k.id] ?? "").trim() })),
    rekomendasi: draft.rekomendasi,
    catatan_rekomendasi: draft.catatan.trim() || null,
  };
}

/** Error 422 `scores.N.catatan` / `scores.N.skor` (N = urutan di `scores` yang dikirim) → error per id kriteria. */
export function rowErrorsFrom(fieldErrors: Record<string, string> | undefined, kriteria: InterviewFormCriterion[]): Record<number, string> {
  const out: Record<number, string> = {};
  for (const [key, message] of Object.entries(fieldErrors ?? {})) {
    const m = /^scores\.(\d+)\.(catatan|skor)$/.exec(key);
    const k = m ? kriteria[Number(m[1])] : undefined;
    if (k && (!out[k.id] || m![2] === "catatan")) out[k.id] = message;
  }
  return out;
}

export function groupCriteria(kriteria: InterviewFormCriterion[]) {
  const out: { header: string; items: InterviewFormCriterion[] }[] = [];
  for (const k of kriteria) {
    const header = k.header ?? k.subheader ?? "Kriteria";
    if (!out.length || out[out.length - 1].header !== header) out.push({ header, items: [] });
    out[out.length - 1].items.push(k);
  }
  return out;
}

/** Rata-rata, saran rekomendasi, kelengkapan dan daftar yang belum lengkap dari isian saat ini. */
export function scoringSummary(config: ScoringConfig, draft: ScoringDraft) {
  const filled = config.kriteria.filter((k) => draft.scores[k.id] != null);
  const average = filled.length ? filled.reduce((s, k) => s + (draft.scores[k.id] ?? 0), 0) / filled.length : null;
  const suggested: InterviewRecommendation | null = (() => {
    if (average == null || (config.batas_lanjut == null && config.batas_pertimbangkan == null)) return null;
    if (config.batas_lanjut != null && average > config.batas_lanjut) return "lanjut";
    if (config.batas_pertimbangkan != null && average > config.batas_pertimbangkan) return "pertimbangkan";
    return "tidak_lanjut";
  })();
  const differs = draft.rekomendasi != null && suggested != null && draft.rekomendasi !== suggested;
  const minNote = Math.max(1, config.min_karakter_catatan);
  const minCriterionNote = Math.max(1, config.min_catatan_kriteria);
  // kriteria opsional yang tidak diberi skor tidak butuh catatan
  const shortNotes = config.kriteria.filter((k) => (!k.opsional || draft.scores[k.id] != null) && textLength(draft.notes[k.id]) < minCriterionNote).length;
  const unscored = config.kriteria.filter((k) => !k.opsional && draft.scores[k.id] == null).length;
  const recNoteShort = differs && textLength(draft.catatan) < minNote;
  const missing = [
    unscored > 0 && `${unscored} kriteria belum diberi skor`,
    shortNotes > 0 && `${shortNotes} catatan kriteria kurang dari ${minCriterionNote} karakter`,
    draft.rekomendasi == null && "rekomendasi belum dipilih",
    recNoteShort && `catatan minimal ${minNote} karakter`,
  ].filter(Boolean) as string[];
  return { filled, average, suggested, differs, minNote, minCriterionNote, complete: missing.length === 0, missing };
}

/** Panduan pemberian skor (kotak teal). */
export function ScoreGuide({ config }: { config: ScoringConfig }) {
  if (!config.panduan_skor.length) return null;
  return (
    <div className="mt-4 rounded-lg border border-teal-100 bg-teal-50 p-4">
      <p className="text-[13px] font-bold text-teal-900">Panduan Pemberian Skor</p>
      <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {config.panduan_skor.map((g) => (
          <div key={g.skor} className="flex gap-2.5">
            <span className={cn("flex size-7 shrink-0 items-center justify-center rounded-md text-[13px] font-bold", scoreTone(g.skor, config.skor_min, config.skor_max).solid)}>
              {g.skor}
            </span>
            <div>
              <p className="text-[13px] font-bold text-heading">{g.label}</p>
              {g.deskripsi && <p className="text-[12px] leading-snug text-body">{g.deskripsi}</p>}
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}

/** Kriteria per kelompok: tombol skor + catatan evaluasi (wajib, minimal N karakter) per baris. */
export function CriteriaEditor({
  config,
  draft,
  setDraft,
  disabled,
  rowErrors,
  onRowEdited,
}: {
  config: ScoringConfig;
  draft: ScoringDraft;
  setDraft: Dispatch<SetStateAction<ScoringDraft>>;
  disabled?: boolean;
  /** Error dari API per id kriteria. */
  rowErrors?: Record<number, string>;
  onRowEdited?: (id: number) => void;
}) {
  const range = useMemo(() => Array.from({ length: config.skor_max - config.skor_min + 1 }, (_, i) => config.skor_min + i), [config.skor_min, config.skor_max]);
  const groups = useMemo(() => groupCriteria(config.kriteria), [config.kriteria]);
  const guideOf = (n: number) => config.panduan_skor.find((g) => g.skor === n)?.label;
  const minNote = Math.max(1, config.min_catatan_kriteria);

  return (
    <>
      {groups.map((g) => {
        const scored = g.items.filter((k) => draft.scores[k.id] != null).length;
        return (
          <section key={g.header} className="mt-6 overflow-hidden rounded-lg border border-line">
            <div className="grid grid-cols-1 gap-1 bg-teal-950 px-4 py-3 text-[11.5px] font-bold tracking-wide text-white sm:grid-cols-[5fr_3fr_5fr]">
              <span className="text-[13px]">{g.header.toUpperCase()}</span>
              <span className="hidden sm:block">SKOR · {scored}/{g.items.length}</span>
              <span className="hidden sm:block">CATATAN EVALUASI / PERILAKU YANG MUNCUL</span>
            </div>
            {g.items.map((k, i) => {
              const sel = draft.scores[k.id];
              const note = draft.notes[k.id] ?? "";
              const len = textLength(note);
              const serverError = rowErrors?.[k.id];
              const shortError = len > 0 && len < minNote ? `Catatan minimal ${minNote} karakter (kurang ${minNote - len}).` : null;
              const noteError = serverError ?? shortError;
              return (
                <div key={k.id} className={cn("grid gap-4 p-4 sm:grid-cols-[5fr_3fr_5fr]", i > 0 && "border-t border-line", i % 2 === 1 && "bg-surface")}>
                  <div>
                    <p className="text-[14px] font-bold text-heading">{k.subheader ?? k.header}</p>
                    {k.deskripsi && <p className="mt-1 text-[12.5px] leading-relaxed text-secondary">{k.deskripsi}</p>}
                  </div>
                  <div>
                    <div className="flex flex-wrap gap-1.5" role="radiogroup" aria-label={`Skor ${k.subheader ?? k.header}`}>
                      {range.map((n) => {
                        const on = sel === n;
                        return (
                          <button
                            key={n}
                            type="button"
                            role="radio"
                            aria-checked={on}
                            title={guideOf(n) ? `${n} · ${guideOf(n)}` : String(n)}
                            disabled={disabled}
                            onClick={() => {
                              onRowEdited?.(k.id);
                              setDraft((d) => ({ ...d, scores: { ...d.scores, [k.id]: on ? null : n } }));
                            }}
                            className={cn(
                              "flex size-10 items-center justify-center rounded-md border text-[15px] font-bold transition-colors",
                              on ? scoreTone(n, config.skor_min, config.skor_max).solid : "border-line-strong bg-white text-body hover:border-teal-700",
                            )}
                          >
                            {n}
                          </button>
                        );
                      })}
                    </div>
                    <p className={cn("mt-1.5 text-[12px] font-semibold", sel == null ? "text-subtle" : scoreTone(sel, config.skor_min, config.skor_max).text)}>
                      {sel == null ? "Belum dinilai" : `${sel} · ${guideOf(sel) ?? ""}`}
                    </p>
                  </div>
                  <div>
                    <Textarea
                      value={note}
                      disabled={disabled}
                      aria-invalid={!!noteError}
                      onChange={(e) => {
                        onRowEdited?.(k.id);
                        setDraft((d) => ({ ...d, notes: { ...d.notes, [k.id]: e.target.value } }));
                      }}
                      placeholder={`Wajib, minimal ${minNote} karakter: perilaku / bukti yang ditunjukkan kandidat…`}
                      className="text-[13px]"
                      maxLength={5000}
                    />
                    <div className="mt-1 flex items-start gap-2">
                      {noteError && <p className="flex-1 text-[12px] text-danger-dark">{noteError}</p>}
                      <p className={cn("ml-auto shrink-0 text-[11.5px] font-semibold", len >= minNote ? "text-ok-dark" : "text-subtle")}>
                        {len}/{minNote}
                      </p>
                    </div>
                  </div>
                </div>
              );
            })}
          </section>
        );
      })}
    </>
  );
}

/** Skor rata-rata dari isian saat ini. */
export function AverageRow({ config, filled, average }: { config: ScoringConfig; filled: number; average: number | null }) {
  return (
    <div className="mt-6 flex flex-wrap items-center gap-4 rounded-lg border border-line bg-surface px-5 py-4">
      <p className="flex-1 text-[15px] font-bold text-heading">Skor Rata-rata</p>
      <p className="text-[12.5px] text-muted">
        {filled} dari {config.kriteria.length} dinilai
      </p>
      <p className="text-3xl font-extrabold text-heading">
        {average == null ? "–" : num(average)}
        <span className="text-base font-medium text-muted"> / {config.skor_max}</span>
      </p>
    </div>
  );
}

/** Pilihan rekomendasi (dengan saran dari skor) dan catatan; catatan wajib bila rekomendasi berbeda dari saran. */
export function RecommendationEditor({
  config,
  draft,
  setDraft,
  disabled,
  suggested,
  differs,
  minNote,
  noteError,
  onNoteEdited,
}: {
  config: ScoringConfig;
  draft: ScoringDraft;
  setDraft: Dispatch<SetStateAction<ScoringDraft>>;
  disabled?: boolean;
  suggested: InterviewRecommendation | null;
  differs: boolean;
  minNote: number;
  noteError?: string | null;
  onNoteEdited?: () => void;
}) {
  const rangeOf = (key: InterviewRecommendation) => {
    const pass = config.batas_lanjut;
    const consider = config.batas_pertimbangkan;
    if (pass == null && consider == null) return null;
    if (key === "lanjut") return pass == null ? null : `Rata-rata skor > ${num(pass)}`;
    if (key === "pertimbangkan") return consider == null ? null : pass == null ? `Rata-rata skor > ${num(consider)}` : `Rata-rata skor > ${num(consider)} – ${num(pass)}`;
    return `Skor ${config.skor_min} – ≤ ${num((consider ?? pass)!)}`;
  };

  return (
    <>
      <h2 className="mt-6 text-[15px] font-bold text-heading">Rekomendasi</h2>
      <div className="mt-3 grid gap-3 sm:grid-cols-3">
        {DECISIONS.map((d) => {
          const on = draft.rekomendasi === d.key;
          return (
            <button
              key={d.key}
              type="button"
              disabled={disabled}
              onClick={() => {
                onNoteEdited?.();
                setDraft((cur) => ({ ...cur, rekomendasi: on ? null : d.key }));
              }}
              className={cn("rounded-lg border p-4 text-left transition-colors", on ? cn("border-2", d.ring) : "border-line bg-white hover:border-line-strong")}
            >
              <span className="flex items-center gap-2">
                <span className={cn("size-4 rounded-full border-2", on ? "border-current bg-current" : "border-line-strong", on && d.tone)} />
                <span className={cn("text-[14px] font-bold", on ? d.tone : "text-heading")}>{d.label}</span>
              </span>
              {rangeOf(d.key) && <span className="mt-1 block pl-6 text-[12px] text-muted">{rangeOf(d.key)}</span>}
              {suggested === d.key && (
                <span className={cn("mt-2 ml-6 inline-flex items-center gap-1 rounded-sm border px-1.5 py-0.5 text-[11.5px] font-semibold", d.ring, d.tone)}>
                  <Sparkles className="size-3" /> Saran dari skor
                </span>
              )}
            </button>
          );
        })}
      </div>

      {differs && (
        <p className="mt-3 flex items-start gap-2 rounded-md border border-warn-line bg-warn-soft px-3 py-2 text-[12.5px] text-warn-dark">
          <AlertTriangle className="mt-0.5 size-4 shrink-0" />
          Rekomendasi berbeda dari saran skor ({DECISIONS.find((d) => d.key === suggested)?.label}). Jelaskan alasannya di catatan, minimal {minNote} karakter.
        </p>
      )}

      <label htmlFor="catatan" className="mt-5 block text-[14px] font-bold text-heading">
        Catatan{differs && <span className="text-danger"> *</span>}
      </label>
      <Textarea
        id="catatan"
        value={draft.catatan}
        disabled={disabled}
        aria-invalid={!!noteError}
        onChange={(e) => {
          onNoteEdited?.();
          setDraft((d) => ({ ...d, catatan: e.target.value }));
        }}
        placeholder={differs ? "Wajib: mengapa rekomendasi berbeda dari saran skor?" : "Opsional: kesan umum, kekuatan, hal yang perlu diperhatikan…"}
        className="mt-1.5 min-h-28"
        maxLength={5000}
      />
      <p className="mt-1 text-right text-[11.5px] text-subtle">{textLength(draft.catatan)} karakter</p>
      {noteError && <p className="text-[12.5px] text-danger-dark">{noteError}</p>}
    </>
  );
}
