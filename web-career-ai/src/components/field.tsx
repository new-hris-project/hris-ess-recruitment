"use client";

import type { ReactNode } from "react";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";
import { FieldError } from "./field-error";

export function Field({
  label,
  htmlFor,
  error,
  hint,
  optional,
  required,
  children,
  className,
}: {
  label: string;
  htmlFor?: string;
  error?: string;
  hint?: string;
  optional?: boolean;
  /** tanda bintang merah di label */
  required?: boolean;
  children: ReactNode;
  className?: string;
}) {
  const { t } = useI18n();
  return (
    <div className={cn("flex flex-col gap-1.5", className)}>
      <label htmlFor={htmlFor} className="text-[13px] font-semibold text-heading">
        {label}
        {required && (
          <span aria-hidden className="ml-0.5 text-danger">
            *
          </span>
        )}
        {optional && <span className="ml-1 font-normal text-subtle">({t.common.optional})</span>}
      </label>
      {children}
      {error ? (
        <FieldError message={error} />
      ) : hint ? (
        <p className="text-[12.5px] text-muted">{hint}</p>
      ) : null}
    </div>
  );
}
