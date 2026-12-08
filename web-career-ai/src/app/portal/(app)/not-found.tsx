import { LinkButton, PageHeader } from "@/components/ui";
import { getI18n } from "@/i18n/server";

/** 404 di dalam portal — diarahkan kembali ke daftar lamaran, bukan ke situs lowongan publik. */
export default async function PortalNotFound() {
  const { t } = await getI18n();
  return (
    <div className="flex flex-col items-start gap-4 py-10">
      <p className="num font-serif text-6xl font-semibold text-teal-100">404</p>
      <PageHeader title={t.portalNotFound.title} description={<p className="max-w-md">{t.portalNotFound.body}</p>} />
      <LinkButton href="/portal">{t.portalNotFound.cta}</LinkButton>
    </div>
  );
}
