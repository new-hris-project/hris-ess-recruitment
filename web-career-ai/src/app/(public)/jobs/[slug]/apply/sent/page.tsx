import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { CheckCircle2 } from "lucide-react";
import { LinkButton } from "@/components/ui";
import { getJobBySlug } from "@/lib/services/jobs";
import { getI18n } from "@/i18n/server";

export async function generateMetadata({ params }: PageProps<"/jobs/[slug]/apply/sent">): Promise<Metadata> {
  const [job, { t }] = await Promise.all([getJobBySlug((await params).slug), getI18n()]);
  return { title: job ? t.apply.sent.metaTitle : t.notFound.metaTitle, robots: { index: false } };
}

/** Konfirmasi lamaran tamu. Tidak ada tracking di sini — status baru terlihat setelah akses portal dikirim. */
export default async function ApplicationSentPage({ params }: PageProps<"/jobs/[slug]/apply/sent">) {
  const [job, { t }] = await Promise.all([getJobBySlug((await params).slug), getI18n()]);
  if (!job) notFound();
  const s = t.apply.sent;

  return (
    <div className="container-page py-10 lg:py-14">
      <CheckCircle2 aria-hidden className="size-10 text-palm-600" />
      <p className="eyebrow mt-6 text-palm-700">{s.eyebrow}</p>
      <h1 className="mt-2 font-serif text-3xl leading-tight font-semibold">{s.title}</h1>
      <p className="mt-2 text-secondary">
        {job.title} · {job.location}
      </p>

      <section className="mt-8 rounded-lg border border-line bg-white p-6">
        <h2 className="text-[15px] font-semibold">{s.next}</h2>
        <ol className="mt-4 space-y-3">
          {s.steps.map((step, i) => (
            <li key={step} className="grid grid-cols-[28px_1fr] gap-3 text-sm leading-relaxed text-body">
              <span className="num font-serif text-lg text-palm-600">{String(i + 1).padStart(2, "0")}</span>
              {step}
            </li>
          ))}
        </ol>
        <p className="mt-5 border-t border-line-soft pt-4 text-sm text-muted">{s.note}</p>
      </section>

      <LinkButton href="/jobs" className="mt-8">
        {s.backToJobs}
      </LinkButton>
    </div>
  );
}
