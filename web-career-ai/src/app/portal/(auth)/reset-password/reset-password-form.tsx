"use client";

import Link from "next/link";
import { useActionState } from "react";
import { resetPasswordAction } from "@/lib/actions/portal";
import { Field } from "@/components/ui";
import { PasswordInput } from "@/components/password-input";
import { FormError, SubmitButton } from "@/components/submit-button";
import { useI18n } from "@/i18n/client";

export function ResetPasswordForm({ token }: { token: string }) {
  const [state, action] = useActionState(resetPasswordAction, undefined);
  const { t } = useI18n();
  const r = t.portal.auth.reset;
  const linkInvalid = state?.missing?.includes("token");

  return (
    <form action={action} className="space-y-5">
      <input type="hidden" name="token" value={token} />
      <FormError message={state?.error} />
      {linkInvalid ? (
        <Link href="/portal/forgot-password" className="inline-block text-sm font-semibold text-teal-900 hover:underline">
          {r.toForgot}
        </Link>
      ) : (
        <>
          <Field label={r.newPassword} htmlFor="password" hint={r.hint}>
            <PasswordInput id="password" name="password" autoComplete="new-password" required minLength={8} />
          </Field>
          <Field label={r.confirm} htmlFor="confirmPassword">
            <PasswordInput id="confirmPassword" name="confirmPassword" autoComplete="new-password" required />
          </Field>
          <SubmitButton size="lg" className="w-full" pendingText={r.submitting}>
            {r.submit}
          </SubmitButton>
        </>
      )}
    </form>
  );
}
