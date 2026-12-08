"use client";

import { useActionState, useState } from "react";
import { withdrawAction } from "@/lib/actions/portal";
import { Button, Field, Textarea } from "@/components/ui";
import { FormError, SubmitButton } from "@/components/submit-button";
import { useI18n } from "@/i18n/client";

/** Batalkan lamaran (POST /portal/withdraw): alasan wajib, tidak bisa diaktifkan lagi. */
export function WithdrawButton() {
  const { t } = useI18n();
  const p = t.portal.overview;
  const [open, setOpen] = useState(false);
  const [state, action] = useActionState(withdrawAction, undefined);

  if (!open) {
    return (
      <button type="button" onClick={() => setOpen(true)} className="text-sm font-medium text-muted underline-offset-4 hover:text-danger-dark hover:underline">
        {p.withdraw}
      </button>
    );
  }

  return (
    <form action={action} className="space-y-4 rounded-lg border border-danger-line bg-white p-4">
      <p className="text-sm leading-relaxed text-heading">{p.withdrawConfirm}</p>
      <FormError message={state?.error} />
      <Field label={p.withdrawReason} htmlFor="alasan">
        <Textarea id="alasan" name="alasan" required minLength={3} maxLength={500} />
      </Field>
      <div className="flex justify-end gap-2">
        <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
          {t.portal.form.cancel}
        </Button>
        <SubmitButton variant="danger">{p.yesWithdraw}</SubmitButton>
      </div>
    </form>
  );
}
