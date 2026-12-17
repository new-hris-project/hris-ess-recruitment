import type { Metadata } from "next";
import { PageHeader } from "@/components/ui";
import { getI18n } from "@/i18n/server";
import { LoginForm } from "./login-form";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.auth.login.metaTitle, robots: { index: false } };
}

/**
 * Login portal kandidat (Web B) lewat api-recruitment-login. Tidak ada registrasi: akun dibuat HR di HRIS setelah
 * kandidat terpilih, dan password-nya dikirim lewat email (wajib diganti saat masuk pertama kali).
 */
export default async function LoginPage({ searchParams }: PageProps<"/portal/login">) {
  const [{ t }, { next, expired, reset }] = await Promise.all([getI18n(), searchParams]);
  const l = t.portal.auth.login;
  const notice = reset ? t.portal.auth.reset.done : expired ? l.expired : undefined;

  return (
    <div className="w-full max-w-sm">
      <PageHeader title={l.title} description={<span className="text-sm">{l.subtitle}</span>} />
      <div className="mt-8">
        <LoginForm next={typeof next === "string" ? next : undefined} notice={notice} />
      </div>
    </div>
  );
}
