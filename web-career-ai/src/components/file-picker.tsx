"use client";

import { useState } from "react";
import { FileText, UploadCloud } from "lucide-react";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";
import { fileAllowed, UPLOAD_KINDS, type UploadKind } from "@/lib/uploads";
import { FieldError } from "./field-error";

/**
 * Pemilih file — satu komponen untuk CV, slip gaji, offer letter, dokumen administrasi, dan jawaban tes.
 * Jenis & batas ukuran di lib/uploads.ts (sama dengan aturan API).
 */
export function FilePicker({
  id,
  value,
  onChange,
  kind = "document",
  disabled,
  invalid,
}: {
  id: string;
  value?: string;
  onChange: (fileName: string, file: File) => void;
  kind?: UploadKind;
  disabled?: boolean;
  invalid?: boolean;
}) {
  const { t } = useI18n();
  const [error, setError] = useState(false);
  const k = UPLOAD_KINDS[kind];

  return (
    <div>
      <label
        className={cn(
          "flex cursor-pointer items-center gap-3 rounded-md border border-dashed px-4 py-3 transition-colors hover:border-teal-700 hover:bg-teal-50/50",
          error || invalid ? "border-danger" : "border-line-strong",
          disabled && "pointer-events-none opacity-70",
        )}
      >
        {value ? <FileText aria-hidden className="size-6 shrink-0 text-teal-700" /> : <UploadCloud aria-hidden className="size-6 shrink-0 text-subtle" />}
        <span className="min-w-0 flex-1">
          <span className="block truncate text-sm font-medium text-heading">{value || t.upload.choose}</span>
          <span className="text-[12.5px] text-muted">{value ? t.upload.replace : t.upload.hint[kind]}</span>
        </span>
        <input
          id={id}
          type="file"
          accept={[...k.types, ...k.extensions].join(",")}
          className="sr-only"
          disabled={disabled}
          onChange={(e) => {
            const file = e.target.files?.[0];
            if (!file) return;
            const ok = fileAllowed(file, kind);
            setError(!ok);
            if (ok) onChange(file.name, file);
          }}
        />
      </label>
      <FieldError message={error ? t.upload.invalid[kind] : undefined} className="mt-1.5" />
    </div>
  );
}
