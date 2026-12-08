"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";

/**
 * "Lamaran saya" juga aktif di halaman tahapan dan form yang dikirim ulang (tes, dokumen, MCU, penawaran, form profil / data
 * kandidat) karena semuanya bagian dari lamaran itu.
 */
const ITEMS = [
  { href: "/portal", key: "overview", also: ["/portal/technical-test", "/portal/documents", "/portal/mcu", "/portal/offering", "/portal/forms"] },
  { href: "/portal/form", key: "form" },
  { href: "/portal/notifications", key: "notifications" },
  { href: "/portal/account", key: "account" },
] as const;

const under = (path: string, href: string) => path === href || path.startsWith(`${href}/`);

/** `showForm`: form lamaran ada di tahap proses yang sudah terbuka (tanpa itu menu "Form lamaran" disembunyikan). */
export function PortalNav({ unread, showForm }: { unread: number; showForm: boolean }) {
  const path = usePathname();
  const { t } = useI18n();
  return (
    <nav className="mx-auto flex max-w-6xl gap-1 overflow-x-auto px-2 sm:px-4" aria-label={t.portal.nav.menu}>
      {ITEMS.filter((i) => showForm || i.key !== "form").map((i) => {
        const active = "also" in i ? path === i.href || i.also.some((p) => under(path, p)) : under(path, i.href);
        return (
          <Link
            key={i.href}
            href={i.href}
            aria-current={active ? "page" : undefined}
            className={cn(
              "relative flex shrink-0 items-center gap-2 px-3 py-3 text-sm font-medium transition-colors",
              active ? "text-teal-900" : "text-muted hover:text-heading",
            )}
          >
            {t.portal.nav[i.key]}
            {i.key === "notifications" && unread > 0 && (
              <span className="num rounded-full bg-palm-700 px-1.5 text-[11px] leading-[18px] font-semibold text-white">{unread}</span>
            )}
            {active && <span aria-hidden className="absolute inset-x-3 bottom-0 h-0.5 bg-teal-900" />}
          </Link>
        );
      })}
    </nav>
  );
}
