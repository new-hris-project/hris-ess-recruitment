import { Fronds, Logo } from "@/components/brand";
import { LanguageSwitcher } from "@/components/language-switcher";
import { getI18n } from "@/i18n/server";

export default async function AuthLayout({ children }: LayoutProps<"/">) {
  const { t } = await getI18n();
  return (
    <div className="grid min-h-dvh lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
      <aside className="relative hidden overflow-hidden bg-teal-900 p-10 text-white lg:flex lg:flex-col">
        <Logo tone="light" href="/portal/login" label={t.portal.eyebrow} />
        <div className="relative z-10 mt-auto max-w-sm pb-[max(12rem,15vw)]">
          <p className="font-serif text-[30px] leading-tight">{t.portal.auth.panelTitle}</p>
          <p className="mt-6 text-[15px] leading-relaxed text-teal-100">{t.portal.auth.panelBody}</p>
        </div>
        <Fronds className="pointer-events-none absolute inset-x-0 bottom-0 w-full" />
      </aside>
      <main className="flex flex-col bg-white">
        <div className="flex items-center justify-between gap-4 border-b border-line px-4 py-4 sm:px-8 lg:justify-end lg:border-b-0">
          <span className="lg:hidden">
            <Logo href="/portal/login" label={t.portal.eyebrow} />
          </span>
          <LanguageSwitcher />
        </div>
        <div className="flex flex-1 items-start justify-center px-4 py-10 sm:px-8 lg:items-center lg:py-12">{children}</div>
      </main>
    </div>
  );
}
