"use client";

import { useRouter } from "next/navigation";
import { useTransition } from "react";
import { LOCALES, LOCALE_LABEL } from "@/i18n/config";
import { setLocaleAction } from "@/i18n/actions";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";

/** Toggle ID / EN (default ID). Pilihan disimpan di cookie selama 1 tahun. */
export function LanguageSwitcher({ tone = "light", className }: { tone?: "light" | "dark"; className?: string }) {
  const { locale, t } = useI18n();
  const router = useRouter();
  const [pending, start] = useTransition();

  return (
    <div
      role="group"
      aria-label={t.common.language}
      className={cn(
        "inline-flex rounded-md border p-0.5 text-[12px] font-semibold",
        tone === "light" ? "border-line bg-white" : "border-white/25",
        pending && "opacity-60",
        className,
      )}
    >
      {LOCALES.map((l) => {
        const active = l === locale;
        return (
          <button
            key={l}
            type="button"
            lang={l}
            title={LOCALE_LABEL[l]}
            aria-pressed={active}
            disabled={pending}
            onClick={() => {
              if (active) return;
              start(async () => {
                await setLocaleAction(l);
                router.refresh();
              });
            }}
            className={cn(
              "rounded-[4px] px-2 py-1 uppercase transition-colors",
              active
                ? tone === "light"
                  ? "bg-teal-900 text-white"
                  : "bg-white text-teal-900"
                : tone === "light"
                  ? "text-muted hover:text-heading"
                  : "text-teal-100 hover:text-white",
            )}
          >
            {l}
          </button>
        );
      })}
    </div>
  );
}
