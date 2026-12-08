"use client";

import { useEffect } from "react";
import { RotateCw } from "lucide-react";
import { Button, LinkButton, PageHeader } from "@/components/ui";
import { useI18n } from "@/i18n/client";

/**
 * Tampilan error yang dipakai ulang oleh semua file error.tsx.
 * Pesan asli tidak ditampilkan (di production Next menyembunyikannya); yang ditampilkan
 * hanya kode `digest` supaya bisa dicocokkan dengan log server saat kandidat melapor.
 */
export function ErrorState({
  error,
  retry,
  link,
  className,
}: {
  error: Error & { digest?: string };
  retry: () => void;
  /** Link keluar dari halaman error. Harus tetap di "web" yang sama (publik atau portal). */
  link?: { href: string; label: string };
  className?: string;
}) {
  const { t } = useI18n();

  useEffect(() => {
    // TODO(monitoring): kirim ke layanan pelaporan error bila sudah ada.
    console.error(error);
  }, [error]);

  return (
    <div role="alert" className={className}>
      <PageHeader title={t.error.title} description={<p className="max-w-md">{t.error.body}</p>} />
      <div className="mt-6 flex flex-wrap items-center gap-3">
        <Button onClick={() => retry()}>
          <RotateCw aria-hidden className="size-4" /> {t.error.retry}
        </Button>
        {link && (
          <LinkButton href={link.href} variant="outline">
            {link.label}
          </LinkButton>
        )}
      </div>
      {error.digest && <p className="num mt-6 text-[13px] text-muted">{t.error.code(error.digest)}</p>}
    </div>
  );
}
