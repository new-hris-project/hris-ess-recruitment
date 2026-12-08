import Link from "next/link";
import { ArrowUpRight } from "lucide-react";
import type { Job } from "@/lib/types";
import type { Dict } from "@/i18n/dictionaries";
import { getI18n } from "@/i18n/server";
import { daysUntil } from "@/lib/format";
import { Badge } from "./ui";

export function ClosingBadge({ closingDate, t }: { closingDate: string; t: Dict }) {
  const d = daysUntil(closingDate);
  if (d < 0) return <Badge tone="neutral">{t.jobs.closed}</Badge>;
  if (d <= 7) return <Badge tone="warn">{t.jobs.closesIn(d)}</Badge>;
  return null;
}

/** "Kontrak · 12 bulan · Staff" — bagian yang kosong dilewati. */
export function employmentLine(job: Job, t: Dict) {
  return [
    job.employmentType && t.employment[job.employmentType],
    job.durationMonths && t.job.duration(job.durationMonths),
    job.level,
  ]
    .filter(Boolean)
    .join(" · ");
}

/** Baris lowongan bergaya "daftar" (bukan grid kartu) — mudah dipindai di HP. */
export async function JobRow({ job }: { job: Job }) {
  const { t, f } = await getI18n();
  return (
    <li>
      <Link
        href={`/jobs/${job.slug}`}
        className="group grid gap-x-6 gap-y-2 px-4 py-5 transition-colors hover:bg-teal-50/60 sm:px-6 lg:grid-cols-[minmax(0,1fr)_200px_140px_24px] lg:items-center"
      >
        <div className="min-w-0">
          <p className="mb-1 text-[12px] font-semibold uppercase tracking-[0.12em] text-palm-700">{job.department}</p>
          <h3 className="font-serif text-[20px] leading-snug font-semibold text-heading group-hover:text-teal-900">
            {job.title}
          </h3>
          {job.summary && <p className="mt-1 line-clamp-2 text-sm text-muted lg:line-clamp-1">{job.summary}</p>}
        </div>
        <div className="text-sm text-secondary">
          <p>{job.location}</p>
          <p className="text-muted">{employmentLine(job, t)}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2 text-[13px] text-muted lg:flex-col lg:items-start lg:gap-1">
          <span>{t.jobs.postedAgo(f.relativeDays(job.postedAt))}</span>
          <ClosingBadge closingDate={job.closingDate} t={t} />
        </div>
        <ArrowUpRight
          aria-hidden
          className="hidden size-5 text-subtle transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5 group-hover:text-teal-900 lg:block"
        />
      </Link>
    </li>
  );
}
