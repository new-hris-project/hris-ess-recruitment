import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { SourceTracker } from "@/components/job-actions";
import { BackLink, PageHeader } from "@/components/ui";
import { getJobBySlug } from "@/lib/services/jobs";
import { listProvinces, listSourceInfo } from "@/lib/services/masters";
import { getI18n } from "@/i18n/server";
import { ApplyForm } from "./apply-form";

export async function generateMetadata({ params }: PageProps<"/jobs/[slug]/apply">): Promise<Metadata> {
  const [job, { t }] = await Promise.all([getJobBySlug((await params).slug), getI18n()]);
  // lowongan tidak ada: judul tab ikut halaman 404, bukan "Kirim lamaran"
  return { title: job ? t.apply.metaTitle : t.notFound.metaTitle, robots: { index: false } };
}

/** Lamaran tamu (Web A) — tanpa login; data masuk ke daftar kandidat di HRIS. */
export default async function ApplyPage({ params }: PageProps<"/jobs/[slug]/apply">) {
  const { slug } = await params;
  const [job, { t }, provinces, sources] = await Promise.all([getJobBySlug(slug), getI18n(), listProvinces(), listSourceInfo()]);
  if (!job) notFound();
  const a = t.apply;

  return (
    <div className="container-page py-10 lg:py-14">
      <SourceTracker />
      <BackLink href={`/jobs/${slug}`}>{a.back}</BackLink>
      <PageHeader className="mt-8" eyebrow={a.applyingFor} title={job.title} description={`${job.department} · ${job.location}`} />

      {job.status !== "OPEN" ? (
        <p className="mt-8 rounded-md border border-warn-line bg-warn-soft p-4 text-sm text-warn-dark">{a.closed}</p>
      ) : (
        <>
          <p className="mt-6 text-sm text-muted">{a.intro}</p>
          <ApplyForm jobId={job.id} provinces={provinces} sources={sources} />
        </>
      )}
    </div>
  );
}
