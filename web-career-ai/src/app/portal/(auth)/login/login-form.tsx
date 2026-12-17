"use client";

import Link from "next/link";
import { useActionState } from "react";
import { loginAction } from "@/lib/actions/portal";
import { Field, Input } from "@/components/ui";
import { PasswordInput } from "@/components/password-input";
import { FormError, SubmitButton } from "@/components/submit-button";
import { useI18n } from "@/i18n/client";

export function LoginForm({ next, notice }: { next?: string; notice?: string }) {
  const [state, action] = useActionState(loginAction, undefined);
  const { t } = useI18n();
  const l = t.portal.auth.login;
  return (
    <form action={action} className="space-y-5">
      <input type="hidden" name="next" value={next ?? ""} />
      {notice && !state?.error && (
        <p role="status" className="rounded-md border border-ok-line bg-ok-soft px-4 py-3 text-sm text-ok-dark">
          {notice}
        </p>
      )}
      <FormError message={state?.error} />
      <Field label={l.email} htmlFor="email">
        <Input id="email" name="email" type="email" autoComplete="email" defaultValue={state?.email} required />
      </Field>
      <Field label={l.password} htmlFor="password">
        <PasswordInput id="password" name="password" autoComplete="current-password" required />
      </Field>
      <div className="flex justify-end">
        <Link href="/portal/forgot-password" className="text-sm font-medium text-teal-900 hover:underline">
          {l.forgot}
        </Link>
      </div>
      <SubmitButton size="lg" className="w-full" pendingText={l.submitting}>
        {l.submit}
      </SubmitButton>
    </form>
  );
}
