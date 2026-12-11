import Link from "next/link";
import { ArrowRight, Search } from "lucide-react";
import { Fronds } from "@/components/brand";
import { JobRow } from "@/components/job-row";
import { getFacets, listOpenJobs } from "@/lib/services/jobs";
import { getI18n } from "@/i18n/server";

// Konten "About" diambil dari first-resources.com (Corporate Profile; Vision, Mission & Values), diparafrasekan.

export default async function Home() {
  const [{ t }, latest, facets] = await Promise.all([getI18n(), listOpenJobs(), getFacets()]);
  const h = t.home;

  return (
    <>
      {/* Hero */}
      <section className="border-b border-line bg-white">
        <div className="container-page grid gap-10 pt-12 pb-14 lg:grid-cols-[1.15fr_1fr] lg:gap-14 lg:pt-20 lg:pb-20">
          <div className="flex flex-col justify-center">
            <p className="eyebrow mb-5 text-palm-700">{h.eyebrow}</p>
            <h1 className="font-serif text-[40px] leading-[1.06] font-semibold tracking-[-0.01em] sm:text-[54px]">{h.title}</h1>
            <p className="mt-5 max-w-xl text-[16.5px] leading-relaxed text-secondary">{h.lead}</p>

            <form action="/jobs" className="mt-8 flex max-w-xl gap-2" role="search">
              <label htmlFor="hero-q" className="sr-only">
                {h.searchLabel}
              </label>
              <div className="relative flex-1">
                <Search aria-hidden className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-subtle" />
                <input
                  id="hero-q"
                  name="q"
                  placeholder={h.searchPlaceholder}
                  className="h-12 w-full rounded-md border border-line-strong bg-white pr-3 pl-10 text-[15px] text-ink placeholder:text-subtle focus:border-teal-700 focus:ring-2 focus:ring-teal-100 focus:outline-none"
                />
              </div>
              <button className="h-12 rounded-md bg-teal-900 px-5 text-[15px] font-semibold text-white hover:bg-teal-800">{h.search}</button>
            </form>
          </div>

          {/* Panel kanan: lowongan terbaru di atas motif pelepah */}
          <aside className="relative overflow-hidden rounded-lg bg-teal-900 p-6 text-white sm:p-8">
            <Fronds className="pointer-events-none absolute inset-x-0 bottom-0 w-full" />
            <div className="relative">
              <p className="eyebrow text-teal-200">{h.newlyOpened}</p>
              {/* Tanpa lowongan terbuka: kalimat, bukan panel kosong (QA 11-12-2026) */}
              {!latest.length && <p className="mt-4 text-sm text-teal-200">{h.noOpenJobs}</p>}
              <ul className="mt-4 divide-y divide-white/15">
                {latest.slice(0, 3).map((j) => (
                  <li key={j.id}>
                    <Link href={`/jobs/${j.slug}`} className="group flex items-baseline justify-between gap-4 py-3.5">
                      <span>
                        <span className="block font-serif text-lg leading-snug group-hover:underline group-hover:underline-offset-4">
                          {j.title}
                        </span>
                        <span className="text-[13px] text-teal-200">{j.location}</span>
                      </span>
                      <ArrowRight aria-hidden className="size-4 shrink-0 text-palm-500" />
                    </Link>
                  </li>
                ))}
              </ul>
              <Link href="/jobs" className="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-palm-500 hover:text-white">
                {h.allJobs} <ArrowRight aria-hidden className="size-4" />
              </Link>
            </div>
            <div className="aspect-[5/2]" aria-hidden />
          </aside>
        </div>
      </section>

      {/* 01 Tentang */}
      <section className="container-page py-16">
        <div className="grid gap-10 md:grid-cols-[220px_1fr]">
          <p className="eyebrow">{h.aboutEyebrow}</p>
          <div>
            <h2 className="max-w-2xl font-serif text-3xl leading-tight font-semibold">{h.aboutTitle}</h2>
            <dl className="mt-8 grid border-t border-line md:grid-cols-3">
              {h.facts.map((f) => (
                <div key={f.k} className="border-b border-line py-5 md:border-b-0 md:pr-6 md:[&:not(:first-child)]:border-l md:[&:not(:first-child)]:pl-6">
                  <dt className="text-[13px] font-semibold text-palm-700">{f.k}</dt>
                  <dd className="mt-2 text-[15px] leading-relaxed text-body">{f.v}</dd>
                </div>
              ))}
            </dl>
            <p className="mt-6 max-w-2xl border-l-2 border-palm-500 pl-4 text-[15px] leading-relaxed text-secondary">{h.sustainability}</p>

            {/* Visi, misi & nilai — sumber: first-resources.com/about-us/vision-mission-values */}
            <div className="mt-12 grid overflow-hidden rounded-lg border border-line bg-white lg:grid-cols-[5fr_7fr]">
              <div className="relative overflow-hidden bg-teal-900 p-6 text-white sm:p-8">
                <p className="eyebrow text-teal-200">{h.visionLabel}</p>
                <p className="relative z-10 mt-3 font-serif text-[26px] leading-snug">{h.vision}</p>
                <div className="relative z-10 mt-8">
                  <p className="eyebrow text-teal-200">{h.valuesLabel}</p>
                  <ul className="mt-3 flex flex-wrap gap-2">
                    {h.values.map((v) => (
                      <li key={v} className="rounded-sm border border-white/25 px-2.5 py-1 text-[13px] font-semibold">
                        {v}
                      </li>
                    ))}
                  </ul>
                </div>
              </div>
              <div className="p-6 sm:p-8">
                <p className="eyebrow">{h.missionLabel}</p>
                <ol className="mt-4 divide-y divide-line-soft">
                  {h.mission.map((m, i) => (
                    <li key={m} className="grid grid-cols-[32px_1fr] gap-3 py-3 first:pt-0 last:pb-0">
                      <span className="num font-serif text-lg text-palm-600">{String(i + 1).padStart(2, "0")}</span>
                      <span className="text-[15px] leading-relaxed text-body">{m}</span>
                    </li>
                  ))}
                </ol>
              </div>
            </div>
          </div>
        </div>
      </section>

      {/* 02 Lowongan & departemen */}
      <section className="border-t border-line bg-white">
        <div className="container-page py-16">
          <div className="grid gap-10 md:grid-cols-[220px_1fr]">
            <div>
              <p className="eyebrow">{h.jobsEyebrow}</p>
              {/* Pintasan filter: departemen & daerah kerja → /jobs dengan query yang sama dengan filter di sana */}
              <div className="mt-6 hidden space-y-6 md:block">
                <FacetLinks title={t.jobs.filters.department} param="department" items={facets.departments} />
                <FacetLinks title={t.jobs.filters.location} param="location" items={facets.regions} />
              </div>
            </div>
            <div>
              <div className="flex items-end justify-between gap-4">
                <h2 className="font-serif text-3xl font-semibold">{h.openNow}</h2>
                <Link href="/jobs" className="text-sm font-semibold text-teal-900 hover:underline">
                  {h.seeAll(facets.total)}
                </Link>
              </div>
              {!latest.length && <p className="mt-6 text-sm text-secondary">{h.noOpenJobs}</p>}
              <ul className="mt-6 divide-y divide-line border-y border-line">
                {latest.slice(0, 5).map((j) => (
                  <JobRow key={j.id} job={j} />
                ))}
              </ul>
            </div>
          </div>
        </div>
      </section>
    </>
  );
}

function FacetLinks({ title, param, items }: { title: string; param: "department" | "location"; items: [string, number][] }) {
  return (
    <nav aria-label={title}>
      <p className="mb-2 text-[13px] font-semibold text-heading">{title}</p>
      <ul className="space-y-1 text-sm">
        {items.map(([value, n]) => (
          <li key={value}>
            <Link
              href={`/jobs?${param}=${encodeURIComponent(value)}`}
              className="flex justify-between gap-3 py-1 text-secondary hover:text-teal-900 hover:underline hover:underline-offset-4"
            >
              <span>{value}</span>
              <span className="num text-subtle">{n}</span>
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}
