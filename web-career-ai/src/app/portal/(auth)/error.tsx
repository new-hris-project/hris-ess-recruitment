"use client";

import { ErrorState } from "@/components/error-state";
import { useI18n } from "@/i18n/client";

/** Error di halaman login, ganti password, lupa / reset password. */
export default function AuthError({ error, retry }: { error: Error & { digest?: string }; retry: () => void }) {
  const { t } = useI18n();
  return (
    <ErrorState
      error={error}
      retry={retry}
      link={{ href: "/portal/login", label: t.portal.auth.forgot.back }}
      className="w-full max-w-md"
    />
  );
}
