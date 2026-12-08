"use client";

import { useActionState } from "react";
import { firstPasswordAction, logoutAction } from "@/lib/actions/portal";
import { Field } from "@/components/ui";
import { PasswordInput } from "@/components/password-input";
import { FormError, SubmitButton } from "@/components/submit-button";
import { useI18n } from "@/i18n/client";

export function FirstPasswordForm() {
  const [state, action] = useActionState(firstPasswordAction, undefined);
  const { t } = useI18n();
  const cp = t.portal.auth.changePassword;
  return (
    <div className="space-y-6">
      <form action={action} className="space-y-5">
        <FormError message={state?.error} />
        <Field label={cp.current} htmlFor="current">
          <PasswordInput id="current" name="current" autoComplete="current-password" required />
        </Field>
        <Field label={cp.newPassword} htmlFor="password" hint={cp.hint}>
          <PasswordInput id="password" name="password" autoComplete="new-password" required minLength={8} />
        </Field>
        <Field label={cp.confirm} htmlFor="confirmPassword">
          <PasswordInput id="confirmPassword" name="confirmPassword" autoComplete="new-password" required />
        </Field>
        <SubmitButton size="lg" className="w-full" pendingText={cp.submitting}>
          {cp.submit}
        </SubmitButton>
      </form>
      <form action={logoutAction}>
        <button className="text-sm font-medium text-muted hover:text-heading hover:underline">{cp.logout}</button>
      </form>
    </div>
  );
}
