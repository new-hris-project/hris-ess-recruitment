"use client";

import { ErrorState } from "@/components/error-state";
import { useI18n } from "@/i18n/client";

/** Error di dalam portal (Web B) — diarahkan kembali ke daftar lamaran, bukan ke situs publik. */
export default function PortalError({ error, retry }: { error: Error & { digest?: string }; retry: () => void }) {
  const { t } = useI18n();
  return <ErrorState error={error} retry={retry} link={{ href: "/portal", label: t.portalNotFound.cta }} className="py-10" />;
}
