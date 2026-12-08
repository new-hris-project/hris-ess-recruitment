"use client";

import { ErrorState } from "@/components/error-state";
import "./globals.css";

/**
 * Error di root layout itu sendiri. File ini menggantikan root layout, jadi wajib punya
 * <html>/<body> dan meng-import CSS sendiri. Bahasa memakai default (Indonesia) karena
 * I18nProvider dari root layout tidak ikut dirender.
 */
export default function GlobalError({ error, retry }: { error: Error & { digest?: string }; retry: () => void }) {
  return (
    <html lang="id" className="h-full antialiased">
      <body className="flex min-h-full flex-col bg-page">
        <title>Terjadi kesalahan · First Resources</title>
        <ErrorState error={error} retry={retry} className="flex min-h-dvh flex-col justify-center px-6 sm:px-16" />
      </body>
    </html>
  );
}
