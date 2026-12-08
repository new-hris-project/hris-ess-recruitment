import type { Metadata } from "next";
import { Download } from "lucide-react";
import { getStatus, getTechnicalTests } from "@/lib/services/portal";
import { uploadTestAnswerAction } from "@/lib/actions/portal";
import { Badge, BackLink, EmptyState, PageHeader, Panel, PanelHeader } from "@/components/ui";
import { isPast, wib } from "@/lib/format";
import { getI18n } from "@/i18n/server";
import { UploadForm } from "../upload-form";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.test.metaTitle };
}

const TONE = { assigned: "warn", submitted: "info", passed: "ok", failed: "danger", cancelled: "neutral" } as const;

/** Tes teknis (GET /portal/technical-tests): unduh brief, unggah jawaban ZIP sampai batas waktu. */
export default async function TechnicalTestPage() {
  const [{ t, f }, tests, me] = await Promise.all([getI18n(), getTechnicalTests(), getStatus()]);
  const tt = t.portal.test;
  const inProcess = me.status_rekrutmen === "in_process";

  return (
    <div className="max-w-3xl space-y-6">
      <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
      <PageHeader title={tt.title} description={tt.intro} />
      {tests.length === 0 ? (
        <Panel>
          <EmptyState title={tt.none} body={tt.intro} />
        </Panel>
      ) : (
        tests.map((test) => {
          const expired = !!test.deadline && isPast(test.deadline);
          const open = inProcess && (test.status === "assigned" || test.status === "submitted") && !expired;
          return (
            <Panel key={test.id}>
              <PanelHeader title={test.deskripsi || tt.title} eyebrow={test.deadline ? tt.deadline(f.dateTime(wib(test.deadline))) : undefined} action={<Badge tone={TONE[test.status]}>{tt.status[test.status]}</Badge>} />
              <div className="space-y-4 px-5 py-4 text-sm">
                {test.has_brief && (
                  <a href={`/portal/files/technical-tests/${test.id}/brief`} download className="inline-flex items-center gap-2 font-semibold text-teal-900 hover:underline">
                    <Download aria-hidden className="size-4" /> {tt.downloadBrief}
                  </a>
                )}
                {test.submitted_at && <p className="text-secondary">{tt.sentAt(f.dateTime(wib(test.submitted_at)))}</p>}
                {expired && test.status === "assigned" && <p className="text-warn-dark">{tt.deadlinePassed}</p>}
                {open && (
                  <div className="space-y-1.5">
                    <p className="text-[13px] font-semibold text-heading">{tt.answer}</p>
                    <UploadForm id={`answer-${test.id}`} action={uploadTestAnswerAction.bind(null, test.id)} kind="zip" buttonLabel={test.has_jawaban ? tt.replace : tt.upload} />
                  </div>
                )}
              </div>
            </Panel>
          );
        })
      )}
    </div>
  );
}
