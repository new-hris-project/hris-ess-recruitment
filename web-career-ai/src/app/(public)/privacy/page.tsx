import type { Metadata } from "next";
import { HistoryBackLink } from "@/components/history-back-link";
import { PageHeader } from "@/components/ui";
import { getI18n } from "@/i18n/server";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.privacy.metaTitle, alternates: { canonical: "/privacy" } };
}

// TODO(legal): draft — wajib direview Legal/DPO sebelum go-live.
export default async function PrivacyPage() {
  const { t } = await getI18n();
  return (
    <div className="container-page py-10 lg:py-14">
      <HistoryBackLink fallback="/">{t.privacy.back}</HistoryBackLink>
      <PageHeader className="mt-6" size="lg" eyebrow={t.privacy.eyebrow} title={t.privacy.title} />
      <ol className="mt-10 space-y-8">
        {t.privacy.sections.map(([title, body], i) => (
          <li key={title} className="grid gap-2 border-t border-line pt-6 sm:grid-cols-[60px_1fr]">
            <span className="num font-serif text-xl text-palm-600">{String(i + 1).padStart(2, "0")}</span>
            <div>
              <h2 className="font-semibold">{title}</h2>
              <p className="mt-2 leading-relaxed text-secondary">{body}</p>
            </div>
          </li>
        ))}
      </ol>
    </div>
  );
}
