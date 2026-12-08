import type { Metadata } from "next";
import Link from "next/link";
import { getNotifications } from "@/lib/services/portal";
import { markNotificationsReadAction } from "@/lib/actions/portal";
import { EmptyState, PageHeader, Panel, PanelHeader } from "@/components/ui";
import { SubmitButton } from "@/components/submit-button";
import { wib } from "@/lib/format";
import { notificationsSeenAt } from "@/lib/session";
import { getI18n } from "@/i18n/server";
import { notificationText } from "../notification-text";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.notifications.metaTitle };
}

/**
 * Tujuan tiap notifikasi: halaman tahapnya, atau halaman utama portal. Riwayat lama masih bisa memuat `document_administration`
 * (dulu tahap, sekarang form administrasi).
 */
const STEP_HREF: Record<string, string> = {
  document_administration: "/portal/documents",
  offering: "/portal/offering",
  mcu: "/portal/mcu",
};

/** Form ditampilkan di halaman utama portal (per tahap), bukan di halaman tahapnya; surat MCU di halaman MCU. */
function notificationHref(aksi: string, step: string | null) {
  if (aksi === "form_confirmed" || aksi === "form_rejected") return "/portal";
  if (aksi === "mcu_letter_issued" || aksi === "mcu_letter_reissued") return "/portal/mcu";
  return (step && STEP_HREF[step]) || "/portal";
}

/** Riwayat lamaran yang relevan bagi kandidat (GET /portal/notifications). Status "dibaca" disimpan di browser. */
export default async function NotificationsPage() {
  const [{ t, f }, items, seenAt] = await Promise.all([getI18n(), getNotifications(), notificationsSeenAt()]);
  const nt = t.portal.notifications;
  const unread = items.filter((n) => n.at > seenAt).length;

  return (
    <div className="max-w-3xl space-y-6">
      <PageHeader title={nt.title} description={nt.subtitle} />
      <Panel>
        <PanelHeader
          title={nt.title}
          action={
            unread > 0 && (
              <form action={markNotificationsReadAction}>
                <SubmitButton variant="ghost" size="sm">
                  {nt.markAll}
                </SubmitButton>
              </form>
            )
          }
        />
        {items.length ? (
          <ul className="divide-y divide-line-soft">
            {items.map((n) => {
              const isNew = n.at > seenAt;
              const step = n.tahapan;
              const stepLabel = step ? ((t.portal.step.label as Record<string, string>)[step] ?? t.portal.step.legacy[step]) : undefined;
              return (
                <li key={n.id} className={isNew ? "bg-palm-50/40" : ""}>
                  <Link href={notificationHref(n.aksi, step)} className="flex gap-3 px-5 py-4 hover:bg-surface">
                    <span aria-label={isNew ? nt.unread : undefined} className={`mt-2 size-2 shrink-0 rounded-full ${isNew ? "bg-palm-600" : "bg-transparent"}`} />
                    <span className="min-w-0">
                      <span className="block font-semibold text-heading">{notificationText(n, t)}</span>
                      <span className="mt-1 block text-[12.5px] text-muted">
                        {[stepLabel, f.dateTime(wib(n.at))].filter(Boolean).join(" · ")}
                      </span>
                    </span>
                  </Link>
                </li>
              );
            })}
          </ul>
        ) : (
          <EmptyState title={nt.empty} body={nt.subtitle} />
        )}
      </Panel>
    </div>
  );
}
