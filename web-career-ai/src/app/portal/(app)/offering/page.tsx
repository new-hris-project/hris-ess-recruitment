import type { Metadata } from "next";
import { Download, FileText } from "lucide-react";
import { getOffering, getProcess } from "@/lib/services/portal";
import { uploadSignedAction } from "@/lib/actions/portal";
import { BackLink, EmptyState, PageHeader, Panel, PanelHeader } from "@/components/ui";
import { wib } from "@/lib/format";
import { getI18n } from "@/i18n/server";
import { UploadForm } from "../upload-form";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.offering.metaTitle };
}

/**
 * Penawaran kerja (GET /portal/offering): offer letter dari payroll, diunduh, ditandatangani dan diunggah kembali. Form C&B ada di
 * halamannya sendiri (/portal/offering/cnb). Salinan bertanda tangan yang sudah diunggah tetap bisa dibuka.
 */
export default async function OfferingPage() {
  const [{ t, f }, offering, process] = await Promise.all([getI18n(), getOffering(), getProcess()]);
  const o = t.portal.offering;
  const letter = offering?.letter;

  if (!offering || !letter?.letter_uploaded_at) {
    return (
      <div className="max-w-3xl space-y-6">
        <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
        <PageHeader title={o.title} />
        <Panel>
          <EmptyState title={o.letterTitle} body={o.letterWaiting} />
        </Panel>
      </div>
    );
  }

  const open = offering.status === "open" && process.status_rekrutmen === "in_process";
  const canSign = open && letter.signed_status !== "approved";

  return (
    <div className="max-w-3xl space-y-6">
      <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
      <PageHeader title={o.title} description={offering.status !== "open" ? o.statusClosed : undefined} />

      <Panel>
        <PanelHeader title={o.letterTitle} eyebrow={o.letterSent(f.dateTime(wib(letter.letter_uploaded_at)))} />
        <div className="space-y-4 px-5 py-4 text-sm">
          <ol className="list-decimal space-y-1 pl-5 text-secondary">
            {o.letterSteps.map((s) => (
              <li key={s}>{s}</li>
            ))}
          </ol>
          <a href="/portal/files/offering/letter" download className="inline-flex items-center gap-2 font-semibold text-teal-900 hover:underline">
            <Download aria-hidden className="size-4" /> {o.download}
          </a>
          {letter.signed_status && (
            <div className="space-y-1.5 rounded-md border border-line px-3 py-2.5">
              <p className={letter.signed_status === "rejected" ? "text-danger-dark" : "text-ok-dark"}>
                {o.signedStatus[letter.signed_status]}
                {letter.signed_status === "rejected" && letter.alasan_ditolak && ` ${o.rejectedReason(letter.alasan_ditolak)}`}
              </p>
              <a href="/portal/files/offering/signed" download className="inline-flex items-center gap-1.5 font-medium text-teal-900 hover:underline">
                <FileText aria-hidden className="size-4" /> {letter.signed_nama_file ?? o.viewSigned}
                {letter.signed_uploaded_at && <span className="font-normal text-muted">· {f.date(wib(letter.signed_uploaded_at))}</span>}
              </a>
            </div>
          )}
          {canSign && (
            <div className="space-y-1.5">
              <p className="text-[13px] font-semibold text-heading">{o.signed}</p>
              <UploadForm id="signed" action={uploadSignedAction} kind="document" buttonLabel={o.uploadSigned} />
            </div>
          )}
          <p className="text-[12.5px] text-muted">{o.negotiate}</p>
        </div>
      </Panel>
    </div>
  );
}
