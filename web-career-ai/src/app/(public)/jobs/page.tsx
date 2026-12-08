import type { Metadata } from "next";
import { Suspense } from "react";
import { JobFilters } from "@/components/job-filters";
import { JobRow } from "@/components/job-row";
import { EmptyState, LinkButton, PageHeader } from "@/components/ui";
import { getFacets, listOpenJobs } from "@/lib/services/jobs";
import { getI18n } from "@/i18n/server";
import type { EmploymentType } from "@/lib/types";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.jobs.metaTitle, description: t.jobs.metaDescription, alternates: { canonical: "/jobs" } };
}

export default async function JobsPage({ searchParams }: PageProps<"/jobs">) {
  const sp = await searchParams;
  const one = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v);
  const filters = {
    q: one(sp.q),
    department: one(sp.department),
    location: one(sp.location),
    type: one(sp.type) as EmploymentType | undefined,
  };
  const [{ t }, jobs, facets] = await Promise.all([getI18n(), listOpenJobs(filters), getFacets()]);
  const filtered = Object.values(filters).some(Boolean);

  return (
    <div className="container-page py-10 lg:py-14">
      <PageHeader
        size="lg"
        className="num mb-8"
        eyebrow={t.jobs.eyebrow}
        title={filtered ? t.jobs.countMatching(jobs.length) : t.jobs.countOpen(facets.total)}
      />

      <Suspense>
        <JobFilters departments={facets.departments} regions={facets.regions} />
      </Suspense>

      <div className="mt-6 overflow-hidden rounded-lg border border-line bg-white">
        {jobs.length ? (
          <ul className="divide-y divide-line">
            {jobs.map((j) => (
              <JobRow key={j.id} job={j} />
            ))}
          </ul>
        ) : (
          <EmptyState
            title={t.jobs.emptyTitle}
            body={t.jobs.emptyBody}
            action={
              <LinkButton href="/jobs" variant="outline" size="sm">
                {t.jobs.seeAll}
              </LinkButton>
            }
          />
        )}
      </div>
    </div>
  );
}
