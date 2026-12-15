"use client";

import type { MouseEvent, ReactNode } from "react";
import { useRouter } from "next/navigation";
import { BackLink } from "./ui";

/**
 * Link "kembali" untuk halaman yang bisa dibuka dari mana saja (mis. kebijakan privasi dari footer atau form lamaran):
 * kembali ke halaman sebelumnya di situs ini. Tanpa halaman sebelumnya (dibuka di tab baru / link langsung) menuju `fallback`.
 */
export function HistoryBackLink({ fallback, children }: { fallback: string; children: ReactNode }) {
  const router = useRouter();
  const onClick = (e: MouseEvent) => {
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return; // buka di tab baru tetap memakai href
    // canGoBack hanya menghitung riwayat dari situs ini, jadi tidak pernah keluar ke situs lain
    const nav = (window as { navigation?: { canGoBack?: boolean } }).navigation;
    if (!nav?.canGoBack) return;
    e.preventDefault();
    router.back();
  };
  return (
    <BackLink href={fallback} onClick={onClick}>
      {children}
    </BackLink>
  );
}
