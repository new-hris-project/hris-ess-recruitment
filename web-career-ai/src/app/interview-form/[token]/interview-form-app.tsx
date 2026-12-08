"use client";

import { useEffect, useState, useTransition, type FormEvent, type ReactNode } from "react";
import { AlertTriangle, CheckCircle2, Clock, KeyRound, Lock, PencilLine } from "lucide-react";
import { ConfirmDialog } from "@/components/confirm-dialog";
import {
  AverageRow,
  CriteriaEditor,
  draftFrom,
  RecommendationEditor,
  rowErrorsFrom,
  ScoreGuide,
  scoringSummary,
  toSubmission,
  type ScoringConfig,
  type ScoringDraft,
} from "@/components/interview-scoring";
import { Button, Input } from "@/components/ui";
import { cn, wib } from "@/lib/format";
import { openInterviewForm, submitInterviewForm } from "@/lib/actions/interview-form";
import type { InterviewFormData, InterviewFormStatus } from "@/lib/interview-form-types";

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

/** Draft tersimpan di browser ini supaya isian tidak hilang bila tab tertutup (dihapus setelah dikirim). */
const draftKey = (token: string) => `interview-form:${token}`;

export function InterviewFormApp({ token, status }: { token: string; status: InterviewFormStatus | null }) {
  const [form, setForm] = useState<InterviewFormData | null>(null);
  const [nik, setNik] = useState("");
  // terkirim di sesi halaman ini: form langsung ditutup tanpa perlu refresh
  const [sent, setSent] = useState<{ at: string | null; again: boolean } | null>(null);
  // "Ubah form" pada form yang sudah dikirim (belum disetujui): lewat NIK lagi lalu isian tersimpan
  const [editing, setEditing] = useState(false);

  if (!status) {
    return <Notice icon={<Lock className="size-6" />} title="Link tidak ditemukan" body="Link form penilaian ini tidak ditemukan atau sudah diganti dengan link baru. Gunakan link terbaru dari email Anda, atau hubungi recruiter." />;
  }
  if (!editing && (sent || status.state === "submitted")) {
    // kiriman di sesi ini selalu menunggu persetujuan, jadi masih bisa diubah
    const canEdit = sent ? true : !!status.can_edit;
    if (!canEdit && status.review_status === "approved") {
      return (
        <Notice
          tone="ok"
          icon={<CheckCircle2 className="size-6" />}
          title="Form penilaian sudah disetujui"
          body="Terima kasih. Form ini sudah disetujui penyetuju sehingga tidak bisa diubah lagi."
        />
      );
    }
    const at = sent ? sent.at : status.submitted_at;
    return (
      <Notice
        tone="ok"
        icon={<CheckCircle2 className="size-6" />}
        title={sent?.again ? "Perubahan form sudah dikirim" : "Form penilaian sudah dikirim"}
        body={
          (at ? `Terima kasih. Form ini dikirim pada ${fmt(at)} dan menunggu persetujuan.` : "Terima kasih. Form ini sudah dikirim dan menunggu persetujuan.") +
          (canEdit ? " Form masih bisa diubah selama belum disetujui penyetuju." : "")
        }
        action={
          canEdit && (
            <Button
              type="button"
              variant="outline"
              className="mt-5"
              onClick={() => {
                setForm(null);
                setEditing(true);
              }}
            >
              <PencilLine className="size-4" /> Ubah form
            </Button>
          )
        }
      />
    );
  }
  if (status.state === "expired") {
    return <Notice icon={<Clock className="size-6" />} title="Link sudah berakhir" body={`Link form ini berlaku sampai ${fmt(status.expires_at, false)}. Hubungi recruiter bila Anda masih perlu mengisi penilaian.`} />;
  }
  if (status.state === "closed") {
    return <Notice icon={<Lock className="size-6" />} title="Interview tidak menerima penilaian" body="Jadwal interview ini sudah dipindah atau ditutup. Gunakan link dari email jadwal terbaru, atau hubungi recruiter." />;
  }
  if (!form) {
    return (
      <NikGate
        token={token}
        expiresAt={status.expires_at}
        editing={editing}
        onCancel={editing ? () => setEditing(false) : undefined}
        onOpen={(n, data) => {
          setNik(n);
          setForm(data);
        }}
      />
    );
  }
  return (
    <FormSheet
      token={token}
      nik={nik}
      data={form}
      resubmit={editing || form.state === "submitted"}
      onCancel={editing ? () => setEditing(false) : undefined}
      onSubmitted={(at) => {
        setSent({ at, again: editing || form.state === "submitted" });
        setEditing(false);
        setForm(null);
      }}
    />
  );
}

function Notice({ icon, title, body, tone = "neutral", action }: { icon: ReactNode; title: string; body: string; tone?: "neutral" | "ok"; action?: ReactNode }) {
  return (
    <div className="mx-auto max-w-xl px-4 py-16 sm:px-6">
      <div className="rounded-lg border border-line bg-white p-8 text-center">
        <div className={cn("mx-auto mb-4 flex size-12 items-center justify-center rounded-full", tone === "ok" ? "bg-ok-soft text-ok-dark" : "bg-surface-muted text-secondary")}>
          {icon}
        </div>
        <h1 className="font-serif text-2xl font-semibold text-heading">{title}</h1>
        <p className="mt-3 text-sm leading-relaxed text-muted">{body}</p>
        {action}
      </div>
    </div>
  );
}

/** Verifikasi NIK sebelum isi form tampil. */
function NikGate({
  token,
  expiresAt,
  editing,
  onCancel,
  onOpen,
}: {
  token: string;
  expiresAt: string | null;
  editing?: boolean;
  onCancel?: () => void;
  onOpen: (nik: string, data: InterviewFormData) => void;
}) {
  const [nik, setNik] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [pending, start] = useTransition();

  const submit = (e: FormEvent) => {
    e.preventDefault();
    start(async () => {
      const res = await openInterviewForm(token, nik);
      if (res.ok) onOpen(nik.trim(), res.data);
      else setError(res.fieldErrors?.nik ?? res.error);
    });
  };

  return (
    <div className="mx-auto max-w-md px-4 py-16 sm:px-6">
      <form onSubmit={submit} className="rounded-lg border border-line bg-white p-7">
        <div className="mb-4 flex size-11 items-center justify-center rounded-full bg-teal-50 text-teal-900">
          <KeyRound className="size-5" />
        </div>
        <h1 className="font-serif text-2xl font-semibold text-heading">{editing ? "Ubah Form Penilaian" : "Form Penilaian Wawancara"}</h1>
        <p className="mt-2 text-sm leading-relaxed text-muted">
          {editing ? (
            <>
              Masukkan <b>NIK</b> Anda untuk membuka lagi penilaian yang sudah dikirim. Form masih bisa diubah selama belum disetujui penyetuju.
            </>
          ) : (
            <>
              Link ini khusus untuk Anda. Masukkan <b>NIK</b> Anda untuk membuka form penilaian kandidat.
            </>
          )}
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
        {onCancel && (
          <Button type="button" variant="ghost" disabled={pending} onClick={onCancel} className="mt-2 w-full">
            Batal
          </Button>
        )}
        {expiresAt && <p className="mt-4 text-center text-[12px] text-subtle">Link berlaku sampai {fmt(expiresAt, false)}.</p>}
      </form>
    </div>
  );
}

function FormSheet({
  token,
  nik,
  data,
  resubmit,
  onCancel,
  onSubmitted,
}: {
  token: string;
  nik: string;
  data: InterviewFormData;
  /** Mengubah form yang sudah dikirim (menunggu persetujuan). */
  resubmit: boolean;
  onCancel?: () => void;
  onSubmitted: (at: string | null) => void;
}) {
  const config: ScoringConfig = { ...data, min_catatan_kriteria: data.min_catatan_kriteria ?? 30 };

  // isian dari API, lalu draft dari browser ini bila ada (form ini baru tampil setelah NIK diperiksa, jadi selalu di browser)
  const [{ draft: initial, restored }] = useState(() => {
    const fromApi = draftFrom(data.kriteria, data.rekomendasi, data.catatan_rekomendasi);
    try {
      const saved = localStorage.getItem(draftKey(token));
      if (saved) {
        const d = JSON.parse(saved) as ScoringDraft;
        return {
          draft: { ...fromApi, ...d, scores: { ...fromApi.scores, ...d.scores }, notes: { ...fromApi.notes, ...d.notes } },
          restored: true,
        };
      }
    } catch {
      // penyimpanan browser tidak tersedia: tetap bisa diisi
    }
    return { draft: fromApi, restored: false };
  });
  const [draft, setDraft] = useState<ScoringDraft>(initial);
  const [confirm, setConfirm] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [noteError, setNoteError] = useState<string | null>(null);
  const [rowErrors, setRowErrors] = useState<Record<number, string>>({});
  const [pending, start] = useTransition();

  // simpan draft setiap perubahan
  useEffect(() => {
    try {
      localStorage.setItem(draftKey(token), JSON.stringify(draft));
    } catch {
      // abaikan
    }
  }, [token, draft]);

  const { filled, average, suggested, differs, minNote, complete, missing } = scoringSummary(config, draft);

  const send = () => {
    setConfirm(false);
    setError(null);
    start(async () => {
      const res = await submitInterviewForm(token, nik, toSubmission(data.kriteria, draft));
      if (res.ok) {
        try {
          localStorage.removeItem(draftKey(token));
        } catch {
          // abaikan
        }
        onSubmitted(res.data.submitted_at);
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

  return (
    <div className="mx-auto w-full max-w-6xl px-4 pb-32 pt-8 sm:px-6">
      <div className="rounded-xl border border-line bg-white p-5 shadow-sm sm:p-8">
        {/* Judul */}
        <div className="flex items-start gap-3">
          <div className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-teal-900">
            <KeyRound className="size-5" />
          </div>
          <div>
            <h1 className="text-lg font-extrabold tracking-wide text-heading sm:text-xl">FORM PENILAIAN WAWANCARA</h1>
            <p className="text-[12.5px] text-muted">Penilaian kandidat dari sisi user · disetujui oleh penyetuju setelah dikirim</p>
          </div>
        </div>

        {/* Identitas */}
        <dl className="mt-6 grid overflow-hidden rounded-lg border border-line bg-surface sm:grid-cols-2">
          {[
            ["Nama Kandidat", data.kandidat],
            ["Posisi", data.posisi],
            ["Tanggal Interview", `${fmt(data.waktu_mulai)}${data.lokasi ? ` · ${data.lokasi}` : ""}`],
            ["Interviewer", data.interviewer.nama ? `${data.interviewer.nama} (${data.interviewer.nik})` : data.interviewer.nik],
          ].map(([k, v], i) => (
            <div key={k} className={cn("flex gap-3 px-4 py-3", i > 0 && "border-t border-line sm:border-t-0", i > 1 && "sm:border-t")}>
              <dt className="w-32 shrink-0 text-[12.5px] text-muted">{k}</dt>
              <dd className="text-[13.5px] font-semibold text-ink">{v ?? "-"}</dd>
            </div>
          ))}
        </dl>

        {data.review_alasan && (
          <div className="mt-4 flex items-start gap-2 rounded-md border border-danger-line bg-danger-soft px-3 py-2.5 text-[13px] text-danger-dark">
            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
            <p>
              <b>Form ini ditolak oleh penyetuju.</b> Alasan: {data.review_alasan}
              <br />
              Perbaiki penilaian di bawah, lalu kirim lagi untuk disetujui.
            </p>
          </div>
        )}

        {resubmit && (
          <p className="mt-4 rounded-md border border-info-line bg-info-soft px-3 py-2 text-[12.5px] text-info-dark">
            Form ini sudah dikirim{data.submitted_at ? ` pada ${fmt(data.submitted_at)}` : ""} dan menunggu persetujuan. Perubahan yang Anda kirim akan menggantikan isian sebelumnya dan kembali menunggu persetujuan penyetuju.
          </p>
        )}

        {restored && (
          <p className="mt-4 rounded-md border border-info-line bg-info-soft px-3 py-2 text-[12.5px] text-info-dark">
            Isian yang belum dikirim dari browser ini dipulihkan.
          </p>
        )}

        <p className="mt-6 text-sm leading-relaxed text-body">
          Berikan nilai {data.skor_min}–{data.skor_max} sesuai dengan penilaian Anda, dan sertakan penjelasan pada kolom catatan berdasarkan hasil penilaian tersebut (wajib, minimal {config.min_catatan_kriteria} karakter per kriteria).
        </p>

        <ScoreGuide config={config} />

        <CriteriaEditor config={config} draft={draft} setDraft={setDraft} disabled={pending} rowErrors={rowErrors} onRowEdited={clearRowError} />

        <AverageRow config={config} filled={filled.length} average={average} />

        <RecommendationEditor
          config={config}
          draft={draft}
          setDraft={setDraft}
          disabled={pending}
          suggested={suggested}
          differs={differs}
          minNote={minNote}
          noteError={noteError}
          onNoteEdited={() => setNoteError(null)}
        />
      </div>

      {/* Bar bawah */}
      <div className="fixed inset-x-0 bottom-0 z-10 border-t border-line bg-white/95 backdrop-blur">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-3 px-4 py-3 sm:px-6">
          <div className="min-w-48 flex-1">
            <p className="text-[12.5px] font-semibold text-body">
              {filled.length} dari {data.kriteria.length} kriteria dinilai
            </p>
            <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface-muted">
              <div
                className={cn("h-full rounded-full transition-all", filled.length === data.kriteria.length ? "bg-ok" : "bg-teal-700")}
                style={{ width: `${data.kriteria.length ? (filled.length / data.kriteria.length) * 100 : 0}%` }}
              />
            </div>
          </div>
          {error ? (
            <p className="text-[12.5px] font-semibold text-danger-dark">{error}</p>
          ) : (
            !complete && <p className="text-[12.5px] text-muted">Lengkapi: {missing.join(", ")}.</p>
          )}
          {onCancel && (
            <Button type="button" variant="ghost" size="lg" disabled={pending} onClick={onCancel}>
              Batal
            </Button>
          )}
          <Button type="button" variant="accent" size="lg" disabled={!complete || pending} onClick={() => setConfirm(true)}>
            {pending ? "Mengirim…" : resubmit ? "Kirim Perubahan" : "Kirim Penilaian"}
          </Button>
        </div>
      </div>

      <ConfirmDialog
        open={confirm}
        message={
          resubmit
            ? "Kirim perubahan form penilaian ini? Form kembali menunggu persetujuan. Form masih bisa diubah selama belum disetujui penyetuju."
            : "Kirim form penilaian ini? Setelah dikirim, form menunggu persetujuan. Form masih bisa diubah selama belum disetujui penyetuju."
        }
        confirmLabel="Ya, kirim"
        cancelLabel="Periksa lagi"
        onConfirm={send}
        onCancel={() => setConfirm(false)}
      />
    </div>
  );
}
