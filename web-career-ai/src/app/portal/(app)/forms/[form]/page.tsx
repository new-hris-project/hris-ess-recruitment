import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getProcess, getProfile } from "@/lib/services/portal";
import { listProvinces } from "@/lib/services/masters";
import { findForm, RESUBMIT_FORMS, type ResubmitForm } from "@/lib/portal-types";
import { Badge, BackLink, EmptyState, PageHeader, Panel, PanelHeader } from "@/components/ui";
import { wib } from "@/lib/format";
import { getI18n } from "@/i18n/server";
import { ResubmitFormFields } from "./resubmit-form";

const isResubmitForm = (v: string): v is ResubmitForm => (RESUBMIT_FORMS as readonly string[]).includes(v);

export async function generateMetadata({ params }: PageProps<"/portal/forms/[form]">): Promise<Metadata> {
  const [{ t }, { form }] = await Promise.all([getI18n(), params]);
  return { title: isResubmitForm(form) ? t.portal.processForm.label[form] : t.portal.metaTitle };
}

/**
 * Form profil kandidat (dari lamaran Web A). Hanya bisa diubah setelah HR mengembalikannya; selain itu hanya statusnya yang tampil.
 */
export default async function ResubmitPage({ params }: PageProps<"/portal/forms/[form]">) {
  const { form: jenis } = await params;
  if (!isResubmitForm(jenis)) notFound();

  const [{ t, f }, process] = await Promise.all([getI18n(), getProcess()]);
  const r = t.portal.resubmit;
  const pf = t.portal.processForm;
  const form = findForm(process, jenis);
  const title = pf.label[jenis];
  const canResubmit = !!form?.editable && process.status_rekrutmen === "in_process" && form.status === "rejected";

  const header = (
    <>
      <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
      <PageHeader eyebrow={t.portal.eyebrow} title={title} description={canResubmit ? r.intro : undefined} />
    </>
  );

  if (!form) {
    return (
      <div className="max-w-3xl space-y-6">
        {header}
        <Panel>
          <EmptyState title={r.notInProcess} body={t.portal.overview.nothingToDo} />
        </Panel>
      </div>
    );
  }

  if (!canResubmit) {
    return (
      <div className="max-w-3xl space-y-6">
        {header}
        <Panel>
          <PanelHeader title={title} action={<Badge tone={form.status === "confirmed" ? "ok" : "info"}>{pf.status[form.status]}</Badge>} />
          <div className="space-y-1 px-5 py-4 text-sm text-secondary">
            {form.submitted_at && <p>{r.submittedOn(f.dateTime(wib(form.submitted_at)))}</p>}
            <p>{form.status === "rejected" ? r.notOpen : r.nothingToChange}</p>
          </div>
        </Panel>
      </div>
    );
  }

  const [profile, provinces] = await Promise.all([getProfile(), listProvinces()]);
  return (
    <div className="max-w-3xl space-y-6">
      {header}
      {form.catatan && (
        <div role="status" className="rounded-md border border-danger-line bg-danger-soft px-4 py-3 text-sm text-danger-dark">
          <p className="font-semibold">{r.note}</p>
          <p className="mt-1">{form.catatan}</p>
        </div>
      )}
      <Panel>
        <div className="px-5 py-5">
          <ResubmitFormFields jenis={jenis} profile={profile} provinces={provinces} />
        </div>
      </Panel>
    </div>
  );
}
