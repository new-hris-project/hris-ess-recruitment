import type { Metadata } from "next";
import { LinkButton, PageHeader } from "@/components/ui";
import { getI18n } from "@/i18n/server";
import { ResetPasswordForm } from "./reset-password-form";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.auth.reset.metaTitle, robots: { index: false } };
}

/**
 * Link dari email lupa password (api-recruitment-login): ?token=id|token, sekali pakai, 60 menit. Token baru diperiksa
 * saat dikirim (API tidak punya endpoint cek token), jadi link yang sudah tidak berlaku dijelaskan setelah submit.
 */
export default async function ResetPasswordPage({ searchParams }: PageProps<"/portal/reset-password">) {
  const [{ t }, { token }] = await Promise.all([getI18n(), searchParams]);
  const r = t.portal.auth.reset;
  const value = typeof token === "string" ? token : "";

  if (!value) {
    return (
      <div className="w-full max-w-sm">
        <PageHeader title={r.title} description={<span className="text-sm leading-relaxed">{r.noToken}</span>} />
        <LinkButton href="/portal/forgot-password" className="mt-8">
          {r.toForgot}
        </LinkButton>
      </div>
    );
  }

  return (
    <div className="w-full max-w-sm">
      <PageHeader title={r.title} />
      <div className="mt-8">
        <ResetPasswordForm token={value} />
      </div>
    </div>
  );
}
