"use client";

import { useMemo, useState, useTransition, type FormEvent, type ReactNode } from "react";
import { CheckCircle2, Clock, Hourglass, KeyRound, Lock, PencilLine, ShieldCheck, XCircle } from "lucide-react";
import { ConfirmDialog } from "@/components/confirm-dialog";
import {
  AverageRow,
  CriteriaEditor,
  DECISIONS,
  draftFrom,
  groupCriteria,
  num,
  RecommendationEditor,
  rowErrorsFrom,
  ScoreGuide,
  scoreTone,
  scoringSummary,
  toSubmission,
  type ScoringConfig,
  type ScoringDraft,
} from "@/components/interview-scoring";
import { Button, Input, Textarea } from "@/components/ui";
import { cn, wib } from "@/lib/format";
import { approveInterviewReview, openInterviewReview, rejectInterviewReview, saveInterviewReview } from "@/lib/actions/interview-review";
import type { InterviewReviewData, InterviewReviewState, InterviewReviewStatus } from "@/lib/interview-review-types";

const dateTime = new Intl.DateTimeFormat("id-ID", {
  weekday: "long",
  day: "numeric",
  month: "long",
  year: "numeric",
  hour: "2-digit",
  minute: "2-digit",
  timeZone: "Asia/Jakarta",
});
const dateOnly = new Intl.DateTimeFormat("id-ID", { weekday: "long", day: "numeric", month: "long", year: "numeric", timeZone: "Asia/Jakarta" });
const fmt = (value: string | null, withTime = true) =>
  value ? (withTime ? dateTime : dateOnly).format(new Date(wib(value))) : "-";

export function InterviewReviewApp({ token, status }: { token: string; status: InterviewReviewStatus | null }) {
  const [form, setForm] = useState<InterviewReviewData | null>(null);
  const [nik, setNik] = useState("");
  // keputusan di sesi halaman ini: langsung tampil tanpa perlu refresh
  const [decided, setDecided] = useState<{ state: InterviewReviewState; at: string | null } | null>(null);

  if (!status) {
    return <Notice icon={<Lock className="size-6" />} title="Link tidak ditemukan" body="Link persetujuan ini tidak ditemukan atau sudah diganti dengan link baru. Hubungi recruiter untuk link terbaru." />;
  }
  const state = decided?.state ?? form?.state ?? status.state;
  if (state === "approved") {
    const at = decided?.at ?? form?.reviewed_at ?? status.reviewed_at;
    return <Notice tone="ok" icon={<CheckCircle2 className="size-6" />} title="Form penilaian sudah disetujui" body={at ? `Form ini disetujui pada ${fmt(at)}. Terima kasih.` : "Form ini sudah disetujui. Terima kasih."} />;
  }
  if (state === "rejected") {
    return (
      <Notice
        icon={<XCircle className="size-6" />}
        title="Form penilaian ditolak"
        body="Form ini sudah Anda tolak dan menunggu diperbaiki oleh pengisi form. Setelah dikirim ulang, buka link ini lagi untuk memeriksanya."
      />
    );
  }
  if (state === "waiting") {
    return (
      <Notice
        icon={<Hourglass className="size-6" />}
        title="Form belum siap diperiksa"
        body="Pengisi form belum mengirim form penilaian user (atau sedang memperbaikinya). Buka link ini lagi setelah form dikirim."
      />
    );
  }
  if (state === "expired") {
    return <Notice icon={<Clock className="size-6" />} title="Link sudah berakhir" body={`Link ini berlaku sampai ${fmt(status.expires_at, false)}. Hubungi recruiter bila Anda masih perlu memberi persetujuan.`} />;
  }
  if (state === "closed") {
    return <Notice icon={<Lock className="size-6" />} title="Interview tidak menerima penilaian" body="Jadwal interview ini sudah dipindah atau ditutup. Hubungi recruiter." />;
  }
  if (!form) {
    return (
      <NikGate
        token={token}
        expiresAt={status.expires_at}
        onOpen={(n, data) => {
          setNik(n);
          setForm(data);
        }}
      />
    );
  }
  return <ReviewSheet token={token} nik={nik} data={form} onSaved={setForm} onDecided={(s, at) => setDecided({ state: s, at })} />;
}

function Notice({ icon, title, body, tone = "neutral" }: { icon: ReactNode; title: string; body: string; tone?: "neutral" | "ok" }) {
  return (
    <div className="mx-auto max-w-xl px-4 py-16 sm:px-6">
      <div className="rounded-lg border border-line bg-white p-8 text-center">
        <div className={cn("mx-auto mb-4 flex size-12 items-center justify-center rounded-full", tone === "ok" ? "bg-ok-soft text-ok-dark" : "bg-surface-muted text-secondary")}>
          {icon}
        </div>
        <h1 className="font-serif text-2xl font-semibold text-heading">{title}</h1>
        <p className="mt-3 text-sm leading-relaxed text-muted">{body}</p>
      </div>
    </div>
  );
}

/** Verifikasi NIK penyetuju sebelum isi form tampil. */
function NikGate({ token, expiresAt, onOpen }: { token: string; expiresAt: string | null; onOpen: (nik: string, data: InterviewReviewData) => void }) {
  const [nik, setNik] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [pending, start] = useTransition();

  const submit = (e: FormEvent) => {
    e.preventDefault();
    start(async () => {
      const res = await openInterviewReview(token, nik);
      if (res.ok) onOpen(nik.trim(), res.data);
      else setError(res.fieldErrors?.nik ?? res.error);
    });
  };

  return (
    <div className="mx-auto max-w-md px-4 py-16 sm:px-6">
      <form onSubmit={submit} className="rounded-lg border border-line bg-white p-7">
        <div className="mb-4 flex size-11 items-center justify-center rounded-full bg-teal-50 text-teal-900">
          <ShieldCheck className="size-5" />
        </div>
        <h1 className="font-serif text-2xl font-semibold text-heading">Persetujuan Form Penilaian</h1>
        <p className="mt-2 text-sm leading-relaxed text-muted">
          Link ini khusus untuk Anda sebagai penyetuju. Masukkan <b>NIK</b> Anda untuk membuka form penilaian user yang akan diperiksa.
        </p>
        <label htmlFor="nik" className="mt-6 block text-[13px] font-semibold text-heading">
          NIK
        </label>
        <Input
          id="nik"
          inputMode="numeric"
          autoComplete="off"
          autoFocus
          value={nik}
          onChange={(e) => {
            setNik(e.target.value);
            setError(null);
          }}
          aria-invalid={!!error}
          className="mt-1.5"
          placeholder="Contoh: 9900000001"
        />
        {error && <p className="mt-1.5 text-[12.5px] text-danger-dark">{error}</p>}
        <Button type="submit" disabled={pending || !nik.trim()} className="mt-5 w-full">
          {pending ? "Memeriksa…" : "Buka Form"}
        </Button>
        {expiresAt && <p className="mt-4 text-center text-[12px] text-subtle">Link berlaku sampai {fmt(expiresAt, false)}.</p>}
      </form>
    </div>
  );
}

/**
 * Form user yang dikirim (hanya baca) dengan tombol Setujui / Tolak (alasan wajib). Selama menunggu keputusan (`can_edit`)
 * penyetuju bisa "Ubah penilaian": isian yang sama dengan form pengisi, disimpan lewat /save lalu kembali ke tampilan baca.
 */
function ReviewSheet({
  token,
  nik,
  data,
  onSaved,
  onDecided,
}: {
  token: string;
  nik: string;
  data: InterviewReviewData;
  onSaved: (data: InterviewReviewData) => void;
  onDecided: (state: InterviewReviewState, at: string | null) => void;
}) {
  const min = data.skor_min ?? 0;
  const max = data.skor_max ?? 5;
  const guideOf = (n: number) => data.panduan_skor.find((g) => g.skor === n)?.label;
  const config: ScoringConfig = {
    ...data,
    skor_min: min,
    skor_max: max,
    min_karakter_catatan: data.min_karakter_catatan ?? 0,
    min_catatan_kriteria: data.min_catatan_kriteria ?? 30,
  };
  const [editing, setEditing] = useState(false);
  const [draft, setDraft] = useState<ScoringDraft>(() => draftFrom(data.kriteria, data.rekomendasi, data.catatan_rekomendasi));
  const [rowErrors, setRowErrors] = useState<Record<number, string>>({});
  const [noteError, setNoteError] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  const [confirm, setConfirm] = useState(false);
  const [rejecting, setRejecting] = useState(false);
  const [alasan, setAlasan] = useState("");
  const [alasanError, setAlasanError] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [pending, start] = useTransition();

  const groups = useMemo(() => groupCriteria(data.kriteria), [data]);
  const summary = scoringSummary(config, draft);

  const startEdit = () => {
    setDraft(draftFrom(data.kriteria, data.rekomendasi, data.catatan_rekomendasi));
    setRowErrors({});
    setNoteError(null);
    setError(null);
    setSaved(false);
    setRejecting(false);
    setEditing(true);
  };

  const save = () => {
    setError(null);
    start(async () => {
      const res = await saveInterviewReview(token, nik, toSubmission(data.kriteria, draft));
      if (res.ok) {
        const sent = toSubmission(data.kriteria, draft);
        onSaved({
          ...data,
          kriteria: data.kriteria.map((k, i) => ({ ...k, skor: sent.scores[i].skor, catatan: sent.scores[i].catatan })),
          rekomendasi: sent.rekomendasi,
          catatan_rekomendasi: sent.catatan_rekomendasi,
          rata_rata: summary.average,
        });
        setEditing(false);
        setSaved(true);
        window.scrollTo({ top: 0 });
      } else {
        setError(res.error);
        setRowErrors(rowErrorsFrom(res.fieldErrors, data.kriteria));
        if (res.fieldErrors?.catatan_rekomendasi) setNoteError(res.fieldErrors.catatan_rekomendasi);
      }
    });
  };

  const clearRowError = (id: number) =>
    setRowErrors((cur) => {
      if (!(id in cur)) return cur;
      const next = { ...cur };
      delete next[id];
      return next;
    });

  const approve = () => {
    setConfirm(false);
    setError(null);
    start(async () => {
      const res = await approveInterviewReview(token, nik);
      if (res.ok) {
        onDecided(res.data.state, res.data.reviewed_at);
        window.scrollTo({ top: 0 });
      } else setError(res.error);
    });
  };

  const reject = (e: FormEvent) => {
    e.preventDefault();
    if (!alasan.trim()) {
      setAlasanError("Alasan penolakan wajib diisi.");
      return;
    }
    setError(null);
    start(async () => {
      const res = await rejectInterviewReview(token, nik, alasan);
      if (res.ok) {
        onDecided(res.data.state, res.data.reviewed_at);
        window.scrollTo({ top: 0 });
      } else {
        setError(res.error);
        if (res.fieldErrors?.alasan) setAlasanError(res.fieldErrors.alasan);
      }
    });
  };

  const decision = data.rekomendasi ? DECISIONS.find((d) => d.key === data.rekomendasi) : null;

  return (
    <div className="mx-auto w-full max-w-6xl px-4 pb-32 pt-8 sm:px-6">
      <div className="rounded-xl border border-line bg-white p-5 shadow-sm sm:p-8">
        <div className="flex items-start gap-3">
          <div className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-teal-900">
            <KeyRound className="size-5" />
          </div>
          <div>
            <h1 className="text-lg font-extrabold tracking-wide text-heading sm:text-xl">PERSETUJUAN FORM PENILAIAN WAWANCARA</h1>
            <p className="text-[12.5px] text-muted">
              {editing ? "Ubah skor, catatan atau rekomendasi, lalu simpan perubahan" : "Periksa penilaian user di bawah, lalu setujui atau tolak dengan alasan"}
            </p>
          </div>
          {data.can_edit && !editing && (
            <Button type="button" variant="outline" size="sm" className="ml-auto" disabled={pending} onClick={startEdit}>
              <PencilLine className="size-4" /> Ubah penilaian
            </Button>
          )}
        </div>

        <dl className="mt-6 grid overflow-hidden rounded-lg border border-line bg-surface sm:grid-cols-2">
          {[
            ["Nama Kandidat", data.kandidat],
            ["Posisi", data.posisi],
            ["Tanggal Interview", `${fmt(data.waktu_mulai)}${data.lokasi ? ` · ${data.lokasi}` : ""}`],
            ["Diisi oleh", data.interviewer ? (data.interviewer.nama ? `${data.interviewer.nama} (${data.interviewer.nik})` : data.interviewer.nik) : "-"],
            ["Dikirim", fmt(data.submitted_at)],
            ["Penyetuju", data.penyetuju.nama ? `${data.penyetuju.nama} (${data.penyetuju.nik})` : data.penyetuju.nik],
          ].map(([k, v], i) => (
            <div key={k} className={cn("flex gap-3 px-4 py-3", i > 0 && "border-t border-line sm:border-t-0", i > 1 && "sm:border-t")}>
              <dt className="w-32 shrink-0 text-[12.5px] text-muted">{k}</dt>
              <dd className="text-[13.5px] font-semibold text-ink">{v ?? "-"}</dd>
            </div>
          ))}
        </dl>

        {saved && !editing && (
          <p className="mt-4 flex items-start gap-2 rounded-md border border-ok bg-ok-soft px-3 py-2 text-[12.5px] text-ok-dark">
            <CheckCircle2 className="mt-0.5 size-4 shrink-0" />
            Perubahan penilaian tersimpan. Form masih menunggu keputusan Anda: setujui atau tolak.
          </p>
        )}

        {editing ? (
          <>
            <p className="mt-6 rounded-md border border-info-line bg-info-soft px-3 py-2 text-[12.5px] text-info-dark">
              Anda sedang mengubah penilaian user. Catatan evaluasi setiap kriteria wajib, minimal {config.min_catatan_kriteria} karakter. Setelah disimpan, form tetap menunggu keputusan Anda.
            </p>
            <ScoreGuide config={config} />
            <CriteriaEditor config={config} draft={draft} setDraft={setDraft} disabled={pending} rowErrors={rowErrors} onRowEdited={clearRowError} />
            <AverageRow config={config} filled={summary.filled.length} average={summary.average} />
            <RecommendationEditor
              config={config}
              draft={draft}
              setDraft={setDraft}
              disabled={pending}
              suggested={summary.suggested}
              differs={summary.differs}
              minNote={summary.minNote}
              noteError={noteError}
              onNoteEdited={() => setNoteError(null)}
            />
          </>
        ) : (
          <>
            {groups.map((g) => (
              <section key={g.header} className="mt-6 overflow-hidden rounded-lg border border-line">
                <div className="grid grid-cols-1 gap-1 bg-teal-950 px-4 py-3 text-[11.5px] font-bold tracking-wide text-white sm:grid-cols-[5fr_3fr_5fr]">
                  <span className="text-[13px]">{g.header.toUpperCase()}</span>
                  <span className="hidden sm:block">SKOR</span>
                  <span className="hidden sm:block">CATATAN EVALUASI / PERILAKU YANG MUNCUL</span>
                </div>
                {g.items.map((k, i) => (
                  <div key={k.id} className={cn("grid gap-4 p-4 sm:grid-cols-[5fr_3fr_5fr]", i > 0 && "border-t border-line", i % 2 === 1 && "bg-surface")}>
                    <div>
                      <p className="text-[14px] font-bold text-heading">{k.subheader ?? k.header}</p>
                      {k.deskripsi && <p className="mt-1 text-[12.5px] leading-relaxed text-secondary">{k.deskripsi}</p>}
                    </div>
                    <div className="flex items-start gap-2">
                      {k.skor == null ? (
                        <span className="text-[13px] text-subtle">–</span>
                      ) : (
                        <>
                          <span className={cn("flex size-10 shrink-0 items-center justify-center rounded-md border text-[15px] font-bold", scoreTone(k.skor, min, max).solid)}>{k.skor}</span>
                          {guideOf(k.skor) && <span className="pt-2.5 text-[12.5px] font-semibold text-body">{guideOf(k.skor)}</span>}
                        </>
                      )}
                    </div>
                    <p className="whitespace-pre-line text-[13px] leading-relaxed text-body">{k.catatan || <span className="text-subtle">Tidak ada catatan</span>}</p>
                  </div>
                ))}
              </section>
            ))}

            <div className="mt-6 flex flex-wrap items-center gap-4 rounded-lg border border-line bg-surface px-5 py-4">
              <p className="flex-1 text-[15px] font-bold text-heading">Skor Rata-rata</p>
              <p className="text-3xl font-extrabold text-heading">
                {data.rata_rata == null ? "–" : num(data.rata_rata)}
                <span className="text-base font-medium text-muted"> / {max}</span>
              </p>
            </div>

            <h2 className="mt-6 text-[15px] font-bold text-heading">Rekomendasi</h2>
            {decision ? (
              <p className={cn("mt-3 inline-flex rounded-lg border-2 px-4 py-2.5 text-[14px] font-bold", decision.ring, decision.tone)}>{decision.label}</p>
            ) : (
              <p className="mt-3 text-[13px] text-subtle">–</p>
            )}
            <h2 className="mt-5 text-[14px] font-bold text-heading">Catatan</h2>
            <p className="mt-1.5 whitespace-pre-line rounded-md border border-line bg-surface px-3 py-2.5 text-[13px] leading-relaxed text-body">
              {data.catatan_rekomendasi || <span className="text-subtle">Tidak ada catatan</span>}
            </p>
          </>
        )}

        {rejecting && !editing && (
          <form onSubmit={reject} className="mt-6 rounded-lg border border-danger-line bg-danger-soft/40 p-4">
            <label htmlFor="alasan" className="block text-[14px] font-bold text-heading">
              Alasan penolakan <span className="text-danger">*</span>
            </label>
            <p className="mt-0.5 text-[12.5px] text-muted">Alasan ini ditampilkan ke pengisi form saat memperbaiki penilaiannya.</p>
            <Textarea
              id="alasan"
              autoFocus
              value={alasan}
              disabled={pending}
              aria-invalid={!!alasanError}
              onChange={(e) => {
                setAlasan(e.target.value);
                setAlasanError(null);
              }}
              placeholder="Mis. catatan per kriteria kurang lengkap, skor tidak sesuai dengan catatan…"
              className="mt-2 min-h-28 bg-white"
              maxLength={5000}
            />
            {alasanError && <p className="mt-1 text-[12.5px] text-danger-dark">{alasanError}</p>}
            <div className="mt-3 flex flex-wrap justify-end gap-2">
              <Button type="button" variant="ghost" disabled={pending} onClick={() => setRejecting(false)}>
                Batal
              </Button>
              <Button type="submit" variant="danger" disabled={pending}>
                {pending ? "Mengirim…" : "Tolak Form"}
              </Button>
            </div>
          </form>
        )}
      </div>

      <div className="fixed inset-x-0 bottom-0 z-10 border-t border-line bg-white/95 backdrop-blur">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-end gap-3 px-4 py-3 sm:px-6">
          {error ? (
            <p className="mr-auto text-[12.5px] font-semibold text-danger-dark">{error}</p>
          ) : (
            editing && !summary.complete && <p className="mr-auto text-[12.5px] text-muted">Lengkapi: {summary.missing.join(", ")}.</p>
          )}
          {editing ? (
            <>
              <Button
                type="button"
                variant="ghost"
                size="lg"
                disabled={pending}
                onClick={() => {
                  setEditing(false);
                  setError(null);
                }}
              >
                Batal
              </Button>
              <Button type="button" variant="primary" size="lg" disabled={pending || !summary.complete} onClick={save}>
                {pending ? "Menyimpan…" : "Simpan perubahan"}
              </Button>
            </>
          ) : (
            <>
              <Button type="button" variant="danger" size="lg" disabled={pending || rejecting} onClick={() => setRejecting(true)}>
                Tolak
              </Button>
              <Button type="button" variant="accent" size="lg" disabled={pending} onClick={() => setConfirm(true)}>
                {pending && !rejecting ? "Mengirim…" : "Setujui"}
              </Button>
            </>
          )}
        </div>
      </div>

      <ConfirmDialog
        open={confirm}
        message="Setujui form penilaian user ini? Setelah disetujui, form tidak bisa diubah lagi."
        confirmLabel="Ya, setujui"
        cancelLabel="Periksa lagi"
        onConfirm={approve}
        onCancel={() => setConfirm(false)}
      />
    </div>
  );
}
