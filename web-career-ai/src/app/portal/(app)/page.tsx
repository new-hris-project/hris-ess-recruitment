import type { Metadata } from "next";
import Link from "next/link";
import { ArrowRight, CalendarDays, CalendarPlus, ClipboardList, FileSignature, FileUp, Lock, MapPin, Undo2, Video, Wallet } from "lucide-react";
import { getDocumentRequests, getNotifications, getOffering, getProcess, getStatus } from "@/lib/services/portal";
import { findStep, type CandidateForm, type DocumentRequest, type FormStatus, type PortalInterview, type PortalProcess, type ProcessStep, type RecruitmentStep, type StepProgress } from "@/lib/portal-types";
import { Badge, PageHeader, Panel, PanelHeader } from "@/components/ui";
import { cn, wib } from "@/lib/format";
import { notificationsSeenAt } from "@/lib/session";
import { EMPLOYMENT } from "@/lib/services/jobs";
import { getI18n } from "@/i18n/server";
import { notificationText } from "./notification-text";
import { WithdrawButton } from "./withdraw-button";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.metaTitle };
}

/** Halaman tiap tahap yang punya aksi kandidat; tahap lain cukup ditampilkan di sini. */
const STEP_PAGE: Partial<Record<RecruitmentStep, string>> = {
  offering: "/portal/offering",
  mcu: "/portal/mcu",
};

/** Halaman tempat kandidat mengisi / mengirim ulang tiap form. */
const FORM_PAGE: Record<CandidateForm, string> = {
  profile_form: "/portal/forms/profile_form",
  application_form: "/portal/form",
  cnb_form: "/portal/offering/cnb",
  administration_form: "/portal/documents",
};

const PROGRESS_TONE: Record<StepProgress, "neutral" | "info" | "ok" | "danger"> = {
  not_started: "neutral",
  in_progress: "info",
  passed: "ok",
  failed: "danger",
};

const FORM_TONE: Record<FormStatus, "neutral" | "info" | "ok" | "danger"> = {
  not_started: "neutral",
  submitted: "info",
  confirmed: "ok",
  rejected: "danger",
};

type Todo = { key: string; href: string; icon: typeof ClipboardList; title: string; meta?: string };

export default async function PortalHome({ searchParams }: PageProps<"/portal">) {
  const [{ t, f }, me, process, notifs, seenAt, { welcome }] = await Promise.all([
    getI18n(),
    getStatus(),
    getProcess(),
    getNotifications(),
    notificationsSeenAt(),
    searchParams,
  ]);
  const p = t.portal.overview;
  const active = process.status_rekrutmen === "in_process";
  // permintaan dokumen HR: dipakai kartu "Perlu tindakan" dan daftar tahap, supaya keduanya sepakat
  const documents = active && editableForm(process, "administration_form") ? await getDocumentRequests() : [];
  const docsPending = documents.some(isPendingRequest);
  const docsReturned = documents.some(isReturnedRequest);
  const todo = active ? await todos(process, documents, t, f) : [];
  // Penawaran kerja baru bisa dibuka setelah payroll mengirim offer letter (sebelumnya kandidat cukup mengisi form C&B)
  const offerSent = findStep(process, "offering") ? !!(await getOffering())?.letter?.letter_uploaded_at : false;
  const interview = latestInterview(me.interviews);
  // sesi interview tidak pernah ditutup HR (sama seperti app lama): setelah tahap Interview lolos/gagal, tampilkan hasil tahapnya,
  // bukan "Terjadwal", dan jangan tawarkan tambah ke kalender
  const interviewStep = findStep(process, "interview");
  const interviewOver = interviewStep?.progress === "passed" || interviewStep?.progress === "failed";
  const interviewOpen = !interviewOver && (interview?.status === "scheduled" || interview?.status === "rescheduled");
  const job = me.lowongan;

  return (
    <div className="space-y-8">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <PageHeader eyebrow={t.portal.eyebrow} title={p.hello(me.nama_depan)} description={p.status[me.status_rekrutmen]} />
        <Badge tone={active ? "teal" : me.status_rekrutmen === "completed" ? "ok" : "neutral"}>{p.statusBadge[me.status_rekrutmen]}</Badge>
      </div>

      {welcome && (
        <p role="status" className="rounded-md border border-ok-line bg-ok-soft px-4 py-3 text-sm text-ok-dark">
          {p.welcome}
        </p>
      )}

      <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div className="min-w-0 space-y-6">
          {(me.status_rekrutmen === "failed" || me.status_rekrutmen === "withdrawn") && (
            <p className="rounded-lg border border-line bg-white p-5 text-sm leading-relaxed text-secondary">{p.endedBody}</p>
          )}

          {active && (
            <Panel className={todo.length ? "border-palm-100" : undefined}>
              <PanelHeader eyebrow={p.todoEyebrow} title={todo.length ? p.todoTitle(todo.length) : p.nothingToDo} />
              {todo.length > 0 && (
                <ul className="divide-y divide-line-soft">
                  {todo.map((item) => (
                    <li key={item.key}>
                      <Link href={item.href} className="group flex items-center gap-4 px-5 py-4 hover:bg-palm-50/60">
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-palm-50 text-palm-700">
                          <item.icon aria-hidden className="size-[18px]" />
                        </span>
                        <span className="min-w-0 flex-1">
                          <span className="block font-semibold text-heading">{item.title}</span>
                          {item.meta && <span className="text-sm text-muted">{item.meta}</span>}
                        </span>
                        <ArrowRight aria-hidden className="size-4 shrink-0 text-subtle group-hover:text-palm-700" />
                      </Link>
                    </li>
                  ))}
                </ul>
              )}
            </Panel>
          )}

          <Panel>
            <PanelHeader title={p.steps} hint={p.stepsHint} />
            {process.stages.length ? (
              <ol className="divide-y divide-line-soft">
                {process.stages.map((stage, i) => (
                  <li key={stage.urutan} className="px-5 py-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <p className={cn("text-[12px] font-semibold tracking-wide uppercase", stage.open ? "text-heading" : "text-subtle")}>{p.stage(i + 1)}</p>
                      {stage.passed ? (
                        <Badge tone="ok">{p.stageDone}</Badge>
                      ) : (
                        !stage.open && (
                          <span className="inline-flex items-center gap-1 text-[12px] text-subtle">
                            <Lock aria-hidden className="size-3.5" /> {p.stageLocked}
                          </span>
                        )
                      )}
                    </div>
                    <ul className={cn("mt-3 grid gap-3", stage.steps.length > 1 && "sm:grid-cols-2")}>
                      {stage.steps.map((s) => (
                        <StepCard key={s.tahapan} step={s} open={stage.open} docsPending={docsPending} docsReturned={docsReturned} offerSent={offerSent} t={t} />
                      ))}
                    </ul>
                  </li>
                ))}
              </ol>
            ) : (
              <p className="px-5 py-4 text-sm text-muted">{p.noSteps}</p>
            )}
          </Panel>
        </div>

        <aside className="space-y-6">
          {job && (
            <Panel>
              <PanelHeader eyebrow={p.job} title={job.posisi?.nama ?? job.kode_talent_request} />
              <dl className="space-y-2 px-5 py-4 text-sm">
                {job.department && <Row k={job.perusahaan ? t.job.company : t.jobs.filters.department} v={[job.perusahaan?.nama, job.department.nama].filter(Boolean).join(" · ")} />}
                {job.lokasi && <Row k={t.jobs.filters.location} v={[job.lokasi.nama, job.lokasi.kota].filter(Boolean).join(", ")} />}
                {job.tipe_karyawan && <Row k={t.jobs.filters.type} v={EMPLOYMENT[job.tipe_karyawan.kode] ? t.employment[EMPLOYMENT[job.tipe_karyawan.kode]!] : job.tipe_karyawan.nama} />}
                {me.applied_at && <Row k={p.appliedOn("").trim()} v={f.date(wib(me.applied_at))} />}
              </dl>
            </Panel>
          )}

          {findStep(process, "interview") && (
            <Panel id="interview">
              <PanelHeader eyebrow={interviewOver ? t.portal.step.progress[interviewStep!.progress] : interview ? p.interviewStatus[interview.status] : undefined} title={p.interview} />
              {interview?.waktu_mulai ? (
                <div className="space-y-3 px-5 py-4 text-sm">
                  <p className="font-serif text-xl font-semibold text-heading">{f.dayDate(wib(interview.waktu_mulai))}</p>
                  <p className="num text-secondary">
                    {f.time(wib(interview.waktu_mulai))}
                    {interview.waktu_selesai && `–${f.time(wib(interview.waktu_selesai))}`} WIB
                  </p>
                  {/* the meeting link only while the interview is ahead: once the step passed or failed it leads nowhere */}
                  {interview.mode === "online" && interview.link && !interviewOver ? (
                    <a href={interview.link} target="_blank" rel="noreferrer" className="flex items-start gap-2 font-semibold break-all text-teal-900 hover:underline">
                      <Video aria-hidden className="mt-0.5 size-4 shrink-0" /> {p.joinMeeting}
                    </a>
                  ) : interview.lokasi ? (
                    <p className="flex items-start gap-2 text-secondary">
                      <MapPin aria-hidden className="mt-0.5 size-4 shrink-0" /> {interview.lokasi}
                    </p>
                  ) : null}
                  {interviewOpen && (
                    <a href={`/portal/interviews/${interview.id}/calendar`} className="inline-flex items-center gap-2 font-semibold text-teal-900 hover:underline" download>
                      <CalendarPlus aria-hidden className="size-4" /> {p.addToCalendar}
                    </a>
                  )}
                </div>
              ) : (
                <p className="px-5 py-4 text-sm text-muted">{p.noInterview}</p>
              )}
            </Panel>
          )}

          {me.onboarding?.tanggal_bergabung && (
            <Panel>
              <PanelHeader title={p.joinDate} />
              <p className="flex items-start gap-2 px-5 py-4 text-sm text-secondary">
                <CalendarDays aria-hidden className="mt-0.5 size-4 shrink-0 text-palm-700" />
                {p.joinDateBody(f.dayDate(me.onboarding.tanggal_bergabung))}
              </p>
            </Panel>
          )}

          <Panel>
            <PanelHeader
              title={p.latestNotifications}
              action={
                <Link href="/portal/notifications" className="text-sm font-semibold text-teal-900 hover:underline">
                  {p.seeAll}
                </Link>
              }
            />
            <ul className="divide-y divide-line-soft">
              {notifs.slice(0, 3).map((n) => (
                <li key={n.id} className="px-5 py-3">
                  <p className="flex items-start gap-2 text-sm font-semibold text-heading">
                    {n.at > seenAt && <span aria-label={t.portal.notifications.unread} className="mt-1.5 size-2 shrink-0 rounded-full bg-palm-600" />}
                    {notificationText(n, t)}
                  </p>
                  <p className="mt-0.5 text-[12.5px] text-muted">{f.relativeDays(wib(n.at))}</p>
                </li>
              ))}
              {notifs.length === 0 && <li className="px-5 py-4 text-sm text-muted">{p.noNotifications}</li>}
            </ul>
          </Panel>

          {me.account_expired_at && <p className="text-[12.5px] text-muted">{t.portal.accessUntil(f.dateTime(wib(me.account_expired_at)))}</p>}
          {active && <WithdrawButton />}
        </aside>
      </div>
    </div>
  );
}

function Row({ k, v }: { k: string; v: string }) {
  return (
    <div className="grid grid-cols-[110px_minmax(0,1fr)] gap-3">
      <dt className="text-subtle">{k}</dt>
      <dd className="font-medium text-heading">{v}</dd>
    </div>
  );
}

/** Interview yang dijadwalkan paling akhir dan tidak dibatalkan (API: terbaru dulu). */
function latestInterview(list: PortalInterview[]) {
  return list.find((i) => i.status !== "cancelled") ?? list[0];
}

type I18n = Awaited<ReturnType<typeof getI18n>>;

/**
 * Satu langkah dalam tahapnya: progres, link ke halamannya, dan form-formnya (hanya dikirim API untuk tahap yang terbuka).
 * Tahap yang belum terbuka tampil redup.
 */
function StepCard({
  step,
  open,
  docsPending,
  docsReturned,
  offerSent,
  t,
}: {
  step: ProcessStep;
  open: boolean;
  docsPending: boolean;
  docsReturned: boolean;
  offerSent: boolean;
  t: I18n["t"];
}) {
  const p = t.portal.overview;
  const pf = t.portal.processForm;
  // halaman Penawaran kerja = offer letter: tautannya baru muncul setelah offer letter dikirim
  const href = step.tahapan === "offering" && !offerSent ? undefined : STEP_PAGE[step.tahapan];
  // tahap yang sudah terbuka sedang berjalan bagi kandidat, walau HR belum mulai apa pun di dalamnya
  const progress = open && step.progress === "not_started" ? "in_progress" : step.progress;
  return (
    <li className={cn("rounded-md border border-line p-3", !open && "bg-surface-muted/50 text-muted")}>
      <div className="flex items-start justify-between gap-2">
        <p className={cn("font-semibold", open ? "text-heading" : "text-muted")}>{t.portal.step.label[step.tahapan]}</p>
        <Badge tone={PROGRESS_TONE[progress]}>{t.portal.step.progress[progress]}</Badge>
      </div>
      <p className="mt-0.5 text-sm text-muted">{t.portal.step.hint[step.tahapan]}</p>
      {open && href && step.progress !== "not_started" && (
        <Link href={href} className="mt-1.5 inline-flex items-center gap-1 text-sm font-semibold text-teal-900 hover:underline">
          {p.open} <ArrowRight aria-hidden className="size-3.5" />
        </Link>
      )}
      {step.forms.length > 0 && (
        <ul className="mt-3 space-y-2 border-t border-line-soft pt-3 text-sm">
          {step.forms.map((form) => {
            // dokumen administrasi terbentuk dari template saat tahapnya terbuka; sebelum ada dokumen kandidat menunggu
            const isDocs = form.jenis_form === "administration_form";
            const waitingHr = isDocs && form.editable && !docsPending && form.status === "not_started";
            // form yang harus diisi kandidat dulu sebelum HR bisa melanjutkan
            const toFill = isDocs ? form.editable && docsPending : form.editable && form.status === "not_started";
            // merah hanya untuk yang dikembalikan / ditolak HR (UAT 48); yang belum pernah diisi cukup kuning
            const returned = isDocs ? form.editable && docsReturned : form.status === "rejected";
            // yang sudah dikirim / dikonfirmasi tetap bisa dilihat kandidat (isian dan file yang diunggahnya)
            const viewOnly = !form.editable && (form.status === "submitted" || form.status === "confirmed");
            return (
              <li key={form.jenis_form}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <span className="font-medium text-heading">{pf.label[form.jenis_form]}</span>
                  <Badge tone={returned ? "danger" : toFill ? "warn" : waitingHr ? "neutral" : FORM_TONE[form.status]}>
                    {returned ? pf.status.rejected : toFill ? pf.toFill : waitingHr ? pf.waitingRequest : pf.status[form.status]}
                  </Badge>
                </div>
                {returned && isDocs && <p className="mt-1 font-medium text-danger-dark">{pf.docsReturned}</p>}
                {toFill && !returned && <p className="mt-1 text-muted">{pf.fillNow}</p>}
                {form.catatan && <p className="mt-1 text-danger-dark">{pf.hrNote(form.catatan)}</p>}
                {((form.editable && !waitingHr) || viewOnly) && (
                  <Link href={FORM_PAGE[form.jenis_form]} className="mt-1 inline-flex items-center gap-1 font-semibold text-teal-900 hover:underline">
                    {viewOnly ? p.view : returned ? p.fix : toFill ? pf.fill : p.open} <ArrowRight aria-hidden className="size-3.5" />
                  </Link>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </li>
  );
}

/**
 * Hal yang menunggu kandidat, dari GET /portal/process: form yang dikembalikan HR (dengan catatannya), form lamaran yang belum
 * dikirim, lalu tiap langkah yang sedang berjalan dan punya aksi. Hanya form di tahap yang terbuka yang dihitung.
 */
async function todos(process: PortalProcess, documents: DocumentRequest[], t: I18n["t"], f: I18n["f"]): Promise<Todo[]> {
  const p = t.portal.overview;
  const running = (step: RecruitmentStep) => findStep(process, step)?.progress === "in_progress";
  const editable = (jenis: CandidateForm) => editableForm(process, jenis);
  const items: Todo[] = [];

  const profileForm = editable("profile_form");
  if (profileForm?.status === "rejected") {
    items.push({ key: "profile_form", href: FORM_PAGE.profile_form, icon: Undo2, title: p.todo.returned.profile_form, meta: profileForm.catatan ?? undefined });
  }

  const application = editable("application_form");
  if (application) {
    const returned = application.status === "rejected";
    items.push({ key: "form", href: FORM_PAGE.application_form, icon: returned ? Undo2 : ClipboardList, title: returned ? p.todo.returned.application_form : p.todo.form, meta: application.catatan ?? undefined });
  }

  const cnb = editable("cnb_form");
  const offering = running("offering") ? await getOffering() : null;

  const request = documents.find(isPendingRequest);
  if (request) items.push({ key: "documents", href: "/portal/documents", icon: FileUp, title: p.todo.documents, meta: request.deadline ? p.dueBy(f.date(request.deadline)) : undefined });

  // the C&B form belongs to the candidate now: it is a task whenever the process makes it editable, offering or not
  if (cnb) {
    const returned = cnb.status === "rejected";
    items.push({ key: "cnb", href: FORM_PAGE.cnb_form, icon: returned ? Undo2 : Wallet, title: returned ? p.todo.returned.cnb_form : p.todo.cnb, meta: cnb.catatan ?? undefined });
  }

  if (offering?.status === "open") {
    const letter = offering.letter;
    if (letter?.letter_uploaded_at && (!letter.signed_status || letter.signed_status === "rejected")) {
      items.push({ key: "offer", href: "/portal/offering", icon: FileSignature, title: letter.signed_status === "rejected" ? p.todo.offerRejected : p.todo.offer });
    }
  }
  return items;
}

/** Form yang bisa diisi kandidat di tahap yang sudah terbuka. */
function editableForm(process: PortalProcess, jenis: CandidateForm) {
  return process.stages
    .filter((s) => s.open)
    .flatMap((s) => s.steps.flatMap((step) => step.forms))
    .find((form) => form.jenis_form === jenis && form.editable);
}

/** Permintaan dokumen yang punya dokumen wajib ditolak HR: kandidat harus mengunggah ulang. */
function isReturnedRequest(r: DocumentRequest) {
  return r.status === "open" && r.documents.some((d) => d.wajib !== false && d.status === "rejected");
}

/** Dokumen administrasi yang masih menunggu unggahan kandidat: dokumen wajib yang belum diunggah atau ditolak. */
function isPendingRequest(r: DocumentRequest) {
  return r.status === "open" && r.documents.some((d) => d.wajib !== false && (d.status === "requested" || d.status === "rejected"));
}
