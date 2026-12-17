import type { Metadata } from "next";
import { FileText } from "lucide-react";
import { getCnb, getMasters, getProcess, getProfile } from "@/lib/services/portal";
import { cnbDefsFromTemplate, findForm } from "@/lib/portal-types";
import { uploadPayslipAction } from "@/lib/actions/portal";
import { BackLink, EmptyState, PageHeader, Panel, PanelHeader } from "@/components/ui";
import { wib } from "@/lib/format";
import { getI18n } from "@/i18n/server";
import { UploadForm } from "../../upload-form";
import { CnbForm, DeletePayslipButton } from "../cnb-form";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.offering.cnbTitle };
}

/**
 * Form C&B (GET /portal/cnb) dengan slip gajinya. Halaman sendiri, terpisah dari offer letter (/portal/offering): form ini diisi
 * kandidat sebelum payroll mengirim offer letter. Setelah dikirim form hanya bisa dibaca, slip gaji tetap bisa dibuka.
 */
export default async function CnbPage() {
  const [{ t, f }, cnb, masters, process, profile] = await Promise.all([getI18n(), getCnb(), getMasters(), getProcess(), getProfile()]);
  const o = t.portal.offering;

  if (!cnb) {
    return (
      <div className="space-y-6">
        <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
        <PageHeader title={o.cnbTitle} />
        <Panel>
          <EmptyState title={o.cnbNone} body={t.portal.overview.nothingToDo} />
        </Panel>
      </div>
    );
  }

  const inProcess = process.status_rekrutmen === "in_process";
  // HR memeriksa form C&B: ditolak → submitted_at kembali null (bisa diisi lagi) dan catatan HR tampil di sini
  const cnbForm = findForm(process, "cnb_form");
  const cnbEditable = inProcess && !cnb.submitted_at && cnbForm?.status !== "confirmed";
  const cnbNote =
    cnbForm?.status === "rejected"
      ? { tone: "danger" as const, text: o.cnbReturned, note: cnbForm.catatan }
      : cnbForm?.status === "confirmed"
        ? { tone: "ok" as const, text: o.cnbConfirmed }
        : cnbForm?.status === "submitted"
          ? { tone: "info" as const, text: o.cnbChecking }
          : null;

  return (
    <div className="space-y-6">
      <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
      <PageHeader title={o.cnbTitle} />
      <Panel>
        <PanelHeader title={o.cnbTitle} hint={cnb.submitted_at ? o.cnbSubmitted(f.dateTime(wib(cnb.submitted_at))) : o.cnbIntro} />
        <div className="space-y-4 px-5 py-5">
          {cnbNote && (
            <div
              role="status"
              className={
                cnbNote.tone === "danger"
                  ? "rounded-md border border-danger-line bg-danger-soft px-4 py-3 text-sm text-danger-dark"
                  : cnbNote.tone === "ok"
                    ? "rounded-md border border-ok-line bg-ok-soft px-4 py-3 text-sm text-ok-dark"
                    : "rounded-md border border-info-line bg-info-soft px-4 py-3 text-sm text-info-dark"
              }
            >
              <p>{cnbNote.text}</p>
              {"note" in cnbNote && cnbNote.note && <p className="mt-1">{t.portal.processForm.hrNote(cnbNote.note)}</p>}
            </div>
          )}
          <CnbForm
            cnb={cnb}
            candidate={{
              nama: [profile.nama_depan, profile.nama_belakang].filter(Boolean).join(" "),
              tanggal_lahir: profile.detail?.tanggal_lahir ?? null,
            }}
            components={cnb.definisi?.length ? cnbDefsFromTemplate(cnb.definisi) : masters.cnb_komponen}
            ptkp={masters.tipe_ptkp}
            editable={cnbEditable}
            freshGraduate={!!profile.is_fresh_graduate}
            payslips={
              (cnbEditable || cnb.payslips.length > 0) && (
                <>
                  {/* dua slot wajib (UAT 2026-11-30): bulan terakhir & 1 bulan sebelumnya; unggah ulang menggantikan file */}
                  {([1, 2] as const).map((slot) => {
                    const p = cnb.payslips.find((x) => x.urutan === slot);
                    return (
                      <div key={slot} className="rounded-md border border-line px-3 py-2.5">
                        <div className="flex items-center gap-2">
                          <span className="font-medium text-heading">{slot === 1 ? o.payslipLatest : o.payslipBefore}</span>
                          {!profile.is_fresh_graduate && <span className="rounded bg-danger-soft px-1.5 py-0.5 text-[11px] font-semibold text-danger-dark">{o.payslipRequired}</span>}
                        </div>
                        {p && (
                          <div className="mt-1.5 flex items-center gap-3">
                            <FileText aria-hidden className="size-4 shrink-0 text-teal-700" />
                            <a href={`/portal/files/cnb/payslips/${p.id}/file`} download className="min-w-0 flex-1 truncate font-medium text-teal-900 hover:underline">
                              {p.file_nama_file}
                            </a>
                            {p.file_uploaded_at && <span className="shrink-0 text-[12.5px] text-muted">{f.date(wib(p.file_uploaded_at))}</span>}
                            {cnbEditable && <DeletePayslipButton id={p.id} label={o.deletePayslip} />}
                          </div>
                        )}
                        {cnbEditable && (
                          <div className="mt-2">
                            <UploadForm
                              id={`payslip-${slot}`}
                              action={uploadPayslipAction.bind(null, slot)}
                              kind="document"
                              buttonLabel={p ? o.payslipReplace : o.uploadPayslip}
                            />
                          </div>
                        )}
                      </div>
                    );
                  })}
                  {cnb.payslips.some((p) => p.urutan === null) && (
                    <ul className="divide-y divide-line-soft rounded-md border border-line">
                      {cnb.payslips
                        .filter((p) => p.urutan === null)
                        .map((p) => (
                          <li key={p.id} className="flex items-center gap-3 px-3 py-2">
                            <FileText aria-hidden className="size-4 shrink-0 text-muted" />
                            <span className="shrink-0 text-[12.5px] text-muted">{o.payslipOlder}:</span>
                            <a href={`/portal/files/cnb/payslips/${p.id}/file`} download className="min-w-0 flex-1 truncate text-teal-900 hover:underline">
                              {p.file_nama_file}
                            </a>
                            {cnbEditable && <DeletePayslipButton id={p.id} label={o.deletePayslip} />}
                          </li>
                        ))}
                    </ul>
                  )}
                </>
              )
            }
          />
        </div>
      </Panel>
    </div>
  );
}
