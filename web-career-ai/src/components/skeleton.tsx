"use client";

import type { ReactNode } from "react";
import { cn } from "@/lib/format";
import { useI18n } from "@/i18n/client";

/*
 * Skeleton loading yang dipakai ulang di seluruh situs (dipanggil dari file loading.tsx).
 * `Skeleton` = satu balok abu-abu; `PageSkeleton` = susunan siap pakai per jenis halaman.
 */

/** Satu balok placeholder. Atur ukuran lewat className, mis. `h-4 w-40`. */
export function Skeleton({ className }: { className?: string }) {
  return <div aria-hidden className={cn("animate-pulse rounded-md bg-line", className)} />;
}

/** Beberapa baris teks; baris terakhir lebih pendek seperti paragraf asli. */
export function SkeletonText({ lines = 3, className }: { lines?: number; className?: string }) {
  return (
    <div aria-hidden className={cn("space-y-2", className)}>
      {Array.from({ length: lines }, (_, i) => (
        <Skeleton key={i} className={cn("h-3.5", i === lines - 1 && lines > 1 ? "w-2/3" : "w-full")} />
      ))}
    </div>
  );
}

function HeaderSkeleton() {
  return (
    <div className="space-y-3">
      <Skeleton className="h-3 w-28" />
      <Skeleton className="h-8 w-72 max-w-full" />
      <Skeleton className="h-4 w-96 max-w-full" />
    </div>
  );
}

function PanelSkeleton({ children }: { children: ReactNode }) {
  return <div className="overflow-hidden rounded-lg border border-line bg-white">{children}</div>;
}

function RowsSkeleton({ rows }: { rows: number }) {
  return (
    <ul className="divide-y divide-line-soft">
      {Array.from({ length: rows }, (_, i) => (
        <li key={i} className="flex items-center gap-4 px-5 py-4">
          <Skeleton className="size-9 shrink-0" />
          <div className="flex-1 space-y-2">
            <Skeleton className="h-4 w-1/2" />
            <Skeleton className="h-3 w-1/3" />
          </div>
          <Skeleton className="hidden h-6 w-20 sm:block" />
        </li>
      ))}
    </ul>
  );
}

function FieldsSkeleton({ fields }: { fields: number }) {
  return (
    <div className="grid gap-5 p-5 sm:grid-cols-2">
      {Array.from({ length: fields }, (_, i) => (
        <div key={i} className="space-y-2">
          <Skeleton className="h-3.5 w-24" />
          <Skeleton className="h-10 w-full" />
        </div>
      ))}
    </div>
  );
}

/**
 * Skeleton satu halaman penuh.
 * - `list`: judul + daftar baris (daftar lowongan, dashboard, notifikasi)
 * - `detail`: judul + konten utama + kolom samping (detail lowongan, detail lamaran)
 * - `form`: judul + kolom isian (form lamaran, akun)
 */
export function PageSkeleton({ variant = "list", className }: { variant?: "list" | "detail" | "form"; className?: string }) {
  const { t } = useI18n();
  return (
    <div role="status" aria-live="polite" className={cn("space-y-8", className)}>
      <span className="sr-only">{t.loading}</span>
      <HeaderSkeleton />

      {variant === "list" && (
        <PanelSkeleton>
          <RowsSkeleton rows={5} />
        </PanelSkeleton>
      )}

      {variant === "detail" && (
        <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
          <PanelSkeleton>
            <div className="space-y-6 p-5">
              <SkeletonText lines={4} />
              <SkeletonText lines={3} />
              <SkeletonText lines={5} />
            </div>
          </PanelSkeleton>
          <PanelSkeleton>
            <div className="space-y-4 p-5">
              <Skeleton className="h-4 w-32" />
              <SkeletonText lines={4} />
              <Skeleton className="h-10 w-full" />
            </div>
          </PanelSkeleton>
        </div>
      )}

      {variant === "form" && (
        <PanelSkeleton>
          <FieldsSkeleton fields={6} />
          <div className="flex justify-end border-t border-line-soft px-5 py-4">
            <Skeleton className="h-10 w-32" />
          </div>
        </PanelSkeleton>
      )}
    </div>
  );
}
