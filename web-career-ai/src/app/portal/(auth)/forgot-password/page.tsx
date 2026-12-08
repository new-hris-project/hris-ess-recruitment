import type { Metadata } from "next";
import Link from "next/link";
import { Field, Input, PageHeader } from "@/components/ui";
import { SubmitButton } from "@/components/submit-button";
import { forgotPasswordAction } from "@/lib/actions/portal";
import { getI18n } from "@/i18n/server";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.auth.forgot.metaTitle, robots: { index: false } };
}

/** Lupa password: api-recruitment-login mengirim link ke /portal/reset-password. Jawabannya selalu sama. */
export default async function ForgotPasswordPage({ searchParams }: PageProps<"/portal/forgot-password">) {
  const [{ t }, { sent }] = await Promise.all([getI18n(), searchParams]);
  const fp = t.portal.auth.forgot;

  return (
    <div className="w-full max-w-sm">
      <PageHeader title={fp.title} />
      {sent ? (
        <p role="status" className="mt-4 rounded-md border border-ok-line bg-ok-soft p-4 text-sm text-ok-dark">
          {fp.sent}
        </p>
      ) : (
        <form action={forgotPasswordAction} className="mt-8 space-y-5">
          <p className="text-sm text-muted">{fp.body}</p>
          <Field label={fp.email} htmlFor="email">
            <Input id="email" name="email" type="email" autoComplete="email" required />
          </Field>
          <SubmitButton size="lg" className="w-full">
            {fp.submit}
          </SubmitButton>
        </form>
      )}
      <Link href="/portal/login" className="mt-8 inline-block text-sm font-semibold text-teal-900 hover:underline">
        {fp.back}
      </Link>
    </div>
  );
}
