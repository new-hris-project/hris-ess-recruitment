"use client";

import { ErrorState } from "@/components/error-state";

/**
 * Error yang tidak tertangkap boundary lain (mis. layout portal gagal memuat data HRIS).
 * Tanpa link keluar karena bisa terjadi di Web A maupun Web B.
 */
export default function RootError({ error, retry }: { error: Error & { digest?: string }; retry: () => void }) {
  return <ErrorState error={error} retry={retry} className="flex min-h-dvh flex-col justify-center px-6 sm:px-16" />;
}
