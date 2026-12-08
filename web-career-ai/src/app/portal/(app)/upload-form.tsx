"use client";

import { useState, useTransition } from "react";
import { useRouter } from "next/navigation";
import { Loader2 } from "lucide-react";
import type { ActionState } from "@/lib/actions/portal";
import { Button } from "@/components/ui";
import { FilePicker } from "@/components/file-picker";
import { FormError } from "@/components/submit-button";
import type { UploadKind } from "@/lib/uploads";

/**
 * Satu file → satu server action (dokumen, jawaban tes, slip gaji, offer letter bertanda tangan). `action` sudah
 * diikat ke id-nya di server (action.bind). Halaman dimuat ulang setelah berhasil.
 */
export function UploadForm({
  id,
  action,
  kind,
  buttonLabel,
}: {
  id: string;
  action: (form: FormData) => Promise<ActionState>;
  kind: UploadKind;
  buttonLabel: string;
}) {
  const router = useRouter();
  const [file, setFile] = useState<File>();
  const [error, setError] = useState<string>();
  const [pending, start] = useTransition();

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        if (!file) return;
        start(async () => {
          const form = new FormData();
          form.set("file", file);
          const res = await action(form);
          if (res?.ok) {
            setFile(undefined);
            setError(undefined);
            router.refresh();
          } else setError(res?.error);
        });
      }}
      className="space-y-2"
    >
      <FilePicker id={id} kind={kind} value={file?.name} onChange={(_, f) => setFile(f)} disabled={pending} />
      <FormError message={error} />
      <Button type="submit" size="sm" disabled={!file || pending}>
        {pending && <Loader2 aria-hidden className="size-4 animate-spin" />}
        {buttonLabel}
      </Button>
    </form>
  );
}
