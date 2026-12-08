"use client";

import { ErrorState } from "@/components/error-state";
import { useI18n } from "@/i18n/client";

/** Error di halaman publik (Web A) — header & footer tetap tampil. */
export default function PublicError({ error, retry }: { error: Error & { digest?: string }; retry: () => void }) {
  const { t } = useI18n();
  return (
    <ErrorState
      error={error}
      retry={retry}
      link={{ href: "/jobs", label: t.notFound.cta }}
      className="container-page py-16 lg:py-24"
    />
  );
}
