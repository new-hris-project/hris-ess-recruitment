import { Logo } from "@/components/brand";
import { LinkButton, PageHeader } from "@/components/ui";
import { getI18n } from "@/i18n/server";

export default async function NotFound() {
  const { t } = await getI18n();
  return (
    <div className="container-page flex min-h-dvh flex-col items-start justify-center gap-6">
      <Logo />
      <p className="num font-serif text-7xl font-semibold text-teal-100">404</p>
      <PageHeader title={t.notFound.title} description={<p className="max-w-md">{t.notFound.body}</p>} />
      <LinkButton href="/jobs">{t.notFound.cta}</LinkButton>
    </div>
  );
}
