import { notFound, redirect } from "next/navigation";
import { Logo } from "@/components/brand";
import { LanguageSwitcher } from "@/components/language-switcher";
import { getNotifications, getProcess, getStatus } from "@/lib/services/portal";
import { findForm } from "@/lib/portal-types";
import { logoutAction } from "@/lib/actions/portal";
import { initials } from "@/lib/format";
import { getSession, isKnownPortalUser, notificationsSeenAt } from "@/lib/session";
import { getI18n } from "@/i18n/server";
import { PortalNav } from "./nav";

/** Portal kandidat (Web B) — untuk akun yang dibuat HR di HRIS. Password sementara wajib diganti dulu. */
export default async function PortalLayout({ children }: LayoutProps<"/portal">) {
  const session = await getSession();
  // Pemeriksaan sebenarnya (proxy hanya optimistis): tamu → 404, kandidat yang sesinya habis → login.
  if (!session) {
    if (await isKnownPortalUser()) redirect("/portal/login");
    notFound();
  }
  if (session.mustChangePassword) redirect("/portal/change-password");

  const [{ t }, me, process, notifs, seenAt] = await Promise.all([getI18n(), getStatus(), getProcess(), getNotifications(), notificationsSeenAt()]);
  const unread = notifs.filter((n) => n.at > seenAt).length;
  const fullName = [me.nama_depan, me.nama_belakang].filter(Boolean).join(" ");

  return (
    <div className="flex min-h-dvh flex-col">
      <header className="border-b border-line bg-white print:hidden">
        <div className="container-page flex h-16 items-center justify-between gap-4">
          <Logo href="/portal" label={t.portal.eyebrow} />
          <div className="flex items-center gap-3">
            <LanguageSwitcher />
            <span className="hidden text-right text-sm leading-tight sm:block">
              <span className="block font-semibold text-heading">{fullName}</span>
              <span className="text-[12px] text-muted">{me.email}</span>
            </span>
            <span aria-hidden className="hidden size-9 items-center justify-center rounded-full bg-teal-100 text-[13px] font-semibold text-teal-900 sm:flex">
              {initials(fullName)}
            </span>
            <form action={logoutAction}>
              <button className="rounded-md px-2 py-1.5 text-sm font-medium text-muted hover:bg-surface-muted hover:text-heading">{t.nav.logout}</button>
            </form>
          </div>
        </div>
        <PortalNav unread={unread} showForm={!!findForm(process, "application_form")} />
      </header>
      <main className="container-page flex-1 py-8 lg:py-10">{children}</main>
    </div>
  );
}
