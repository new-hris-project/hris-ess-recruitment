import type { Metadata } from "next";
import { getStatus } from "@/lib/services/portal";
import { PageHeader, Panel, PanelHeader } from "@/components/ui";
import { wib } from "@/lib/format";
import { getI18n } from "@/i18n/server";
import { ChangePasswordForm } from "./change-password-form";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.account.metaTitle };
}

/** Akun dibuat HR (read-only di sini); kandidat hanya bisa mengganti password. */
export default async function AccountPage() {
  const [{ t, f }, me] = await Promise.all([getI18n(), getStatus()]);
  const ac = t.portal.account;

  return (
    <div className="max-w-2xl space-y-6">
      <PageHeader title={ac.title} description={ac.subtitle} />
      <Panel>
        <dl className="grid gap-px bg-line-soft text-sm sm:grid-cols-3">
          {[
            [ac.name, [me.nama_depan, me.nama_belakang].filter(Boolean).join(" ")],
            [ac.email, me.email],
            [ac.until, me.account_expired_at ? f.dateTime(wib(me.account_expired_at)) : "—"],
          ].map(([k, v]) => (
            <div key={k} className="bg-white px-5 py-4">
              <dt className="text-subtle">{k}</dt>
              <dd className="mt-0.5 font-medium break-words text-heading">{v}</dd>
            </div>
          ))}
        </dl>
      </Panel>
      <Panel>
        <PanelHeader title={ac.changePassword} />
        <div className="px-5 py-5">
          <ChangePasswordForm />
        </div>
      </Panel>
    </div>
  );
}
