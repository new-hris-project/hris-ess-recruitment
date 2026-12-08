"use client";

import { useActionState } from "react";
import { changePasswordAction } from "@/lib/actions/portal";
import { Field } from "@/components/ui";
import { PasswordInput } from "@/components/password-input";
import { FormError, SubmitButton } from "@/components/submit-button";
import { useI18n } from "@/i18n/client";

export function ChangePasswordForm() {
  const [state, action] = useActionState(changePasswordAction, undefined);
  const { t } = useI18n();
  const ac = t.portal.account;
  return (
    <form action={action} className="grid max-w-sm gap-5">
      <FormError message={state?.error} />
      {state?.ok && (
        <p role="status" className="text-sm text-ok-dark">
          {ac.saved}
        </p>
      )}
      <Field label={ac.current} htmlFor="current">
        <PasswordInput id="current" name="current" autoComplete="current-password" required />
      </Field>
      <Field label={ac.newPassword} htmlFor="password" hint={t.portal.auth.changePassword.hint}>
        <PasswordInput id="password" name="password" autoComplete="new-password" required minLength={8} />
      </Field>
      <Field label={ac.confirm} htmlFor="confirmPassword">
        <PasswordInput id="confirmPassword" name="confirmPassword" autoComplete="new-password" required />
      </Field>
      <SubmitButton className="justify-self-start">{ac.save}</SubmitButton>
    </form>
  );
}
