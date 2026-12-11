import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Briefcase, CalendarClock, MapPin, Users } from "lucide-react";
import { ApplyLink, ShareJob, SourceTracker } from "@/components/job-actions";
import { ClosingBadge, JobRow, employmentLine } from "@/components/job-row";
import { BackLink } from "@/components/ui";
import { getJobBySlug, relatedJobs } from "@/lib/services/jobs";
import { getI18n } from "@/i18n/server";
import type { Dict } from "@/i18n/dictionaries";
import type { EmploymentType, Job } from "@/lib/types";
import { SITE_URL } from "@/lib/env";

// Halaman dirender per request (bahasa dibaca dari cookie). HTML tetap utuh dari server, jadi aman untuk SEO.

export async function generateMetadata({ params }: PageProps<"/jobs/[slug]">): Promise<Metadata> {
  const job = await getJobBySlug((await params).slug);
  if (!job) return {};
  return {
    title: `${job.title} — ${job.location}`,
    description: job.summary || undefined,
    alternates: { canonical: `/jobs/${job.slug}` },
    robots: job.status === "CLOSED" ? { index: false, follow: true } : undefined,
  };
}

const SCHEMA_TYPE: Record<EmploymentType, string> = {
  FULL_TIME: "FULL_TIME",
  CONTRACT: "CONTRACTOR",
  INTERNSHIP: "INTERN",
  TRAINEE: "OTHER",
};

/** "Yang kami cari": pendidikan, pengalaman, kompetensi wajib, lalu bahasa. */
function requirements(job: Job, t: Dict) {
  return [
    (job.education || job.major) && t.job.qualEducation(job.education ?? null, job.major ?? null),
    job.minExperienceYears !== undefined && t.job.qualExperience(job.minExperienceYears),
    ...job.qualifications,
    ...(job.languages ?? []).map((l) => t.job.qualLanguage(l.language, l.written, l.spoken)),
  ].filter((s): s is string => Boolean(s));
}

/** Structured data untuk Google for Jobs. */
function jobPostingLd(job: Job, t: Dict) {
  const list = (items: string[]) => `<ul>${items.map((i) => `<li>${i}</li>`).join("")}</ul>`;
  return {
    "@context": "https://schema.org/",
    "@type": "JobPosting",
    title: job.title,
    description: `<p>${job.summary}</p><p><strong>Tanggung jawab</strong></p>${list(job.responsibilities)}<p><strong>Kualifikasi</strong></p>${list(requirements(job, t))}`,
    identifier: { "@type": "PropertyValue", name: "First Resources", value: job.ptkNo },
    datePosted: job.postedAt.slice(0, 10),
    validThrough: job.closingDate,
    employmentType: job.employmentType && SCHEMA_TYPE[job.employmentType],
    industry: "Perkebunan kelapa sawit",
    occupationalCategory: job.department,
    totalJobOpenings: job.quota,
    directApply: true,
    hiringOrganization: {
      "@type": "Organization",
      name: "First Resources",
      sameAs: "https://www.first-resources.com",
      logo: `${SITE_URL}/fr-logo.png`,
    },
    jobLocation: {
      "@type": "Place",
      address: {
        "@type": "PostalAddress",
        addressLocality: job.city ?? job.location.split(",")[0],
        addressRegion: job.province ?? job.region,
        addressCountry: "ID",
      },
    },
  };
}

export default async function JobDetail({ params }: PageProps<"/jobs/[slug]">) {
  const [{ t, f }, job] = await Promise.all([getI18n(), getJobBySlug((await params).slug)]);
  if (!job) notFound();
  const closed = job.status === "CLOSED";
  const related = closed ? await relatedJobs(job) : [];

  return (
    <article className="pb-16">
      <SourceTracker />
      {!closed && (
        <script
          type="application/ld+json"
          // JSON.stringify + escape '<' agar aman dari injeksi </script>
          dangerouslySetInnerHTML={{ __html: JSON.stringify(jobPostingLd(job, t)).replace(/</g, "\\u003c") }}
        />
      )}

      <header className="border-b border-line bg-white">
        <div className="container-page pt-8 pb-10">
          <BackLink href="/jobs">{t.job.backToAll}</BackLink>
          <p className="mt-8 text-[12px] font-semibold uppercase tracking-[0.14em] text-palm-700">{job.department}</p>
          <h1 className="mt-2 max-w-3xl font-serif text-4xl leading-tight font-semibold sm:text-[46px]">{job.title}</h1>
          <ul className="mt-5 flex flex-wrap gap-x-6 gap-y-2 text-[14.5px] text-secondary">
            <li className="flex items-center gap-2">
              <MapPin aria-hidden className="size-4 text-subtle" /> {job.location}
            </li>
            {employmentLine(job, t) && (
              <li className="flex items-center gap-2">
                <Briefcase aria-hidden className="size-4 text-subtle" /> {employmentLine(job, t)}
              </li>
            )}
            <li className="flex items-center gap-2">
              <Users aria-hidden className="size-4 text-subtle" /> <span className="num">{t.job.openings(job.quota)}</span>
            </li>
            <li className="flex items-center gap-2">
              <CalendarClock aria-hidden className="size-4 text-subtle" /> <span>{t.job.applyBy(f.date(job.closingDate))}</span>
              <ClosingBadge closingDate={job.closingDate} t={t} />
            </li>
          </ul>
        </div>
      </header>

      {closed && (
        <div className="border-b border-warn-line bg-warn-soft">
          <p className="container-page py-3 text-sm text-warn-dark">
            {t.job.closedNotice(f.date(job.closingDate))}
          </p>
        </div>
      )}

      <div className="container-page grid grid-cols-[minmax(0,1fr)] gap-10 pt-10 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div className="prose-job max-w-2xl space-y-10 text-[15.5px] text-body">
          {job.summary && <p className="font-serif text-[21px] leading-relaxed text-heading">{job.summary}</p>}
          <Section title={t.job.whatYoullDo} items={job.responsibilities} />
          <Section title={t.job.whatWeLookFor} items={requirements(job, t)} />
          <Section title={t.job.niceToHave} items={job.niceToHave ?? []} />
          <Section title={t.job.whatYouGet} items={job.benefits} />
        </div>

        <aside className="lg:sticky lg:top-24 lg:self-start">
          <div className="rounded-lg border border-line bg-white p-5">
            {closed ? (
              <p className="text-sm text-muted">{t.job.closedApply}</p>
            ) : (
              <>
                <ApplyLink slug={job.slug} />
                <p className="mt-3 text-[13px] leading-relaxed text-muted">
                  {t.job.applyHint}
                </p>
              </>
            )}
            <div className="mt-5 border-t border-line-soft pt-5">
              <ShareJob title={t.job.shareTitle(job.title)} path={`/jobs/${job.slug}`} />
            </div>
          </div>
          <dl className="mt-4 grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line bg-line text-[13px]">
            {/* a row with nothing in it is left out (the company is picked at the offering, QA B17); an odd last cell spans the row */}
            {(
              [
                [t.job.ptkNo, job.ptkNo],
                [t.job.company, [job.groupCompany, job.businessUnit].filter(Boolean).join(" · ")],
                [t.job.posted, f.date(job.postedAt)],
                [job.hiringManager ? t.job.manager : t.job.region, job.hiringManager ?? job.province ?? job.region],
              ] as [string, string | null | undefined][]
            )
              .filter(([, v]) => !!v && v.trim() !== "")
              .map(([k, v], i, all) => (
                <Meta key={k} k={k} v={v as string} wide={i === all.length - 1 && all.length % 2 === 1} />
              ))}
          </dl>
        </aside>
      </div>

      {closed && related.length > 0 && (
        <section className="container-page mt-14">
          <h2 className="font-serif text-2xl font-semibold">{t.job.stillOpen}</h2>
          <ul className="mt-4 divide-y divide-line overflow-hidden rounded-lg border border-line bg-white">
            {related.map((j) => (
              <JobRow key={j.id} job={j} />
            ))}
          </ul>
        </section>
      )}

      {!closed && (
        <div className="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-white/95 p-3 backdrop-blur lg:hidden">
          <div className="mx-auto flex max-w-6xl items-center gap-3 px-1">
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-semibold text-heading">{job.title}</p>
              <p className="text-xs text-muted">{t.job.closesShort(f.date(job.closingDate))}</p>
            </div>
            <ApplyLink slug={job.slug} className="h-11 w-auto px-5 text-sm" />
          </div>
        </div>
      )}
    </article>
  );
}

function Section({ title, items }: { title: string; items: string[] }) {
  if (!items.length) return null;
  return (
    <section>
      <h2 className="mb-3 flex items-center gap-3 text-[13px] font-semibold uppercase tracking-[0.12em] text-heading">
        {title}
        <span className="h-px flex-1 bg-line" aria-hidden />
      </h2>
      <ul>
        {/* teks butir bisa kembar (deskripsi HRIS bebas), jadi key pakai urutan */}
        {items.map((item, index) => (
          <li key={index}>{item}</li>
        ))}
      </ul>
    </section>
  );
}

function Meta({ k, v, wide }: { k: string; v: string; wide?: boolean }) {
  return (
    <div className={wide ? "col-span-2 bg-white p-3" : "bg-white p-3"}>
      <dt className="text-subtle">{k}</dt>
      <dd className="mt-0.5 font-medium text-heading">{v}</dd>
    </div>
  );
}

