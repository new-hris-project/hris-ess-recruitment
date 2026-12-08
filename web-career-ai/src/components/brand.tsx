"use client";

import Image from "next/image";
import Link from "next/link";
import { cn } from "@/lib/format";
import { useI18n } from "@/i18n/client";

export function Logo({ href = "/", tone = "dark", label }: { href?: string; tone?: "dark" | "light"; label?: string }) {
  const { t } = useI18n();
  return (
    <Link href={href} className="group flex items-center gap-3" aria-label={label ? `First Resources — ${label}` : t.brand.homeAria}>
      <Image src="/fr-logo.png" alt="" width={22} height={39} priority className="h-[39px] w-auto rounded-[2px]" />
      <span className="flex flex-col leading-none whitespace-nowrap">
        <span
          className={cn(
            "font-serif text-[17px] font-semibold tracking-[0.02em]",
            tone === "dark" ? "text-teal-900" : "text-white",
          )}
        >
          First Resources
        </span>
        <span
          className={cn(
            "mt-1 text-[10.5px] font-semibold uppercase tracking-[0.22em]",
            tone === "dark" ? "text-palm-700" : "text-palm-500",
          )}
        >
          {label ?? t.brand.careers}
        </span>
      </span>
    </Link>
  );
}

/**
 * Motif pelepah sawit, diturunkan dari logo FR: garis lengkung yang memancar
 * dari satu titik. Dipakai sebagai elemen grafis pengganti ilustrasi stok.
 *
 * Seluruh daun berada di dalam viewBox 600×200 dan ditampilkan utuh (`meet`), jadi ujung daun
 * tidak pernah terpotong. Rasio 3:1 — wadahnya cukup diberi lebar, tingginya mengikuti.
 */
export function Fronds({ className, strokeClassName = "stroke-palm-500" }: { className?: string; strokeClassName?: string }) {
  const leaves = Array.from({ length: 11 }, (_, i) => {
    const t = i / 10;
    const ex = 40 + t * 520;
    const ey = 14 + Math.pow(t, 1.6) * 160;
    const cx = 10 + t * 120;
    const cy = 70 + t * 105;
    return `M0 200 Q${cx.toFixed(0)} ${cy.toFixed(0)} ${ex.toFixed(0)} ${ey.toFixed(0)}`;
  });
  return (
    <svg viewBox="0 0 600 200" fill="none" aria-hidden className={cn("aspect-[3/1] h-auto", className)} preserveAspectRatio="xMinYMax meet">
      {leaves.map((d, i) => (
        <path key={i} d={d} className={strokeClassName} strokeWidth={i % 3 === 0 ? 14 : 8} strokeLinecap="round" opacity={0.35 + (i % 4) * 0.15} />
      ))}
      <path d="M-20 214 Q300 140 640 172" className={strokeClassName} strokeWidth={22} strokeLinecap="round" opacity={0.9} />
    </svg>
  );
}
