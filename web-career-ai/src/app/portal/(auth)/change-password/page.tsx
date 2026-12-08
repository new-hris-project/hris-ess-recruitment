import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { PageHeader } from "@/components/ui";
import { getSession } from "@/lib/session";
import { getI18n } from "@/i18n/server";
import { FirstPasswordForm } from "./first-password-form";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.auth.changePassword.metaTitle, robots: { index: false } };
}

/**
 * Masuk pertama kali: password dari email (dibuat sistem, acak) wajib diganti. API portal menolak semua permintaan
 * selama password masih sementara, jadi halaman portal mengarahkan ke sini sampai password diganti.
 */
export default async function ChangePasswordPage() {
  const [{ t }, session] = await Promise.all([getI18n(), getSession()]);
  if (!session) redirect("/portal/login");
  if (!session.mustChangePassword) redirect("/portal");
  const cp = t.portal.auth.changePassword;

  return (
    <div className="w-full max-w-sm">
      <PageHeader eyebrow={cp.eyebrow} title={cp.title} description={<span className="text-sm leading-relaxed">{cp.body}</span>} />
      <p className="mt-4 text-sm text-muted">{session.email}</p>
      <div className="mt-6">
        <FirstPasswordForm />
      </div>
    </div>
  );
}
