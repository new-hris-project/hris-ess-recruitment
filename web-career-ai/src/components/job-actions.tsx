"use client";

import Link from "next/link";
import { useEffect, useState, useSyncExternalStore } from "react";
import { Check, Link2, Share2 } from "lucide-react";
import { buttonClass } from "./ui";
import { useI18n } from "@/i18n/client";

/**
 * Simpan utm_source di cookie 30 hari supaya sumber pelamar tetap tercatat
 * walaupun kandidat baru apply beberapa hari kemudian.
 */
export function SourceTracker() {
  useEffect(() => {
    const src = new URLSearchParams(window.location.search).get("utm_source");
    if (src && /^[\w.-]{1,40}$/.test(src)) {
      document.cookie = `fr_src=${src}; path=/; max-age=${60 * 60 * 24 * 30}; samesite=lax`;
    }
  }, []);
  return null;
}

export function ApplyLink({ slug, className }: { slug: string; className?: string }) {
  const { t } = useI18n();
  return (
    <Link href={`/jobs/${slug}/apply`} className={buttonClass("accent", "lg", className ?? "w-full")}>
      {t.job.applyCta}
    </Link>
  );
}

const useOrigin = () =>
  useSyncExternalStore(
    () => () => {},
    () => window.location.origin,
    () => "",
  );

export function ShareJob({ title, path }: { title: string; path: string }) {
  const [copied, setCopied] = useState(false);
  const origin = useOrigin();
  const { t } = useI18n();
  const url = (src?: string) => `${origin}${path}${src ? `?utm_source=${src}` : ""}`;

  const copy = async () => {
    await navigator.clipboard.writeText(url());
    setCopied(true);
    setTimeout(() => setCopied(false), 1800);
  };

  const share = async () => {
    if (navigator.share) {
      try {
        return await navigator.share({ title, url: url("share") });
      } catch {
        /* dibatalkan pengguna */
      }
    }
    await copy();
  };

  return (
    <div className="flex flex-col gap-3">
      <button type="button" onClick={share} className={buttonClass("outline", "md", "w-full")}>
        {copied ? <Check aria-hidden className="size-4 text-ok" /> : <Share2 aria-hidden className="size-4" />}
        {copied ? t.job.linkCopied : t.job.share}
      </button>
      <div className="flex items-center gap-3 text-[13px] text-muted">
        <span>{t.job.sendVia}</span>
        <a
          className="font-semibold text-teal-900 hover:underline"
          target="_blank"
          rel="noopener noreferrer"
          href={`https://wa.me/?text=${encodeURIComponent(`${title} — ${url("whatsapp")}`)}`}
        >
          WhatsApp
        </a>
        <a
          className="font-semibold text-teal-900 hover:underline"
          target="_blank"
          rel="noopener noreferrer"
          href={`https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(url("linkedin"))}`}
        >
          LinkedIn
        </a>
        <button type="button" onClick={copy} className="inline-flex items-center gap-1 font-semibold text-teal-900 hover:underline">
          <Link2 aria-hidden className="size-3.5" /> {t.job.copy}
        </button>
      </div>
    </div>
  );
}
