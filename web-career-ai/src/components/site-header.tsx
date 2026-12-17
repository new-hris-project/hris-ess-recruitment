import Link from "next/link";
import { getI18n } from "@/i18n/server";
import { getSession } from "@/lib/session";
import { Logo } from "./brand";
import { LanguageSwitcher } from "./language-switcher";
import { LinkButton } from "./ui";

/**
 * Header Web A (publik). Tombol "Masuk" selalu tampil: siapa pun boleh melamar tanpa akun, dan kandidat yang sudah
 * diberi akses portal oleh HRIS masuk dari sini. Saat sudah login, tombolnya menjadi link ke portal.
 */
export async function SiteHeader() {
  const [{ t }, session] = await Promise.all([getI18n(), getSession()]);
  return (
    <header className="sticky top-0 z-30 border-b border-line bg-white/95 backdrop-blur supports-[backdrop-filter]:bg-white/85">
      <div className="container-page flex h-16 items-center justify-between gap-4">
        <Logo />
        <nav className="flex items-center gap-1 text-sm">
          {/* di HP disembunyikan agar header muat; lowongan tetap bisa dibuka dari halaman depan dan footer */}
          <Link href="/jobs" className="hidden rounded-md px-3 py-2 font-medium text-secondary hover:text-teal-900 sm:inline-flex">
            {t.nav.jobs}
          </Link>
          <LinkButton href={session ? "/portal" : "/portal/login"} variant="outline" size="sm" className="ml-1">
            {session ? (
              <>
                {/* di HP label pendek, supaya tidak menempel ke logo */}
                <span className="sm:hidden">Portal</span>
                <span className="hidden sm:inline">{t.nav.portal}</span>
              </>
            ) : (
              t.nav.login
            )}
          </LinkButton>
          <LanguageSwitcher className="ml-1" />
        </nav>
      </div>
    </header>
  );
}

export async function SiteFooter() {
  const { t } = await getI18n();
  return (
    <footer className="mt-auto border-t border-line bg-white">
      <div className="container-page grid gap-8 py-10 text-sm md:grid-cols-[1.4fr_1fr_1fr]">
        <div className="space-y-3">
          <Logo />
          <p className="max-w-sm text-muted">{t.footer.scamNotice}</p>
        </div>
        <div className="space-y-2">
          <p className="eyebrow">{t.footer.candidates}</p>
          <ul className="space-y-1.5 text-secondary">
            <li><Link className="hover:text-teal-900" href="/jobs">{t.footer.allJobs}</Link></li>
          </ul>
        </div>
        <div className="space-y-2">
          <p className="eyebrow">{t.footer.info}</p>
          <ul className="space-y-1.5 text-secondary">
            <li><Link className="hover:text-teal-900" href="/privacy">{t.footer.privacy}</Link></li>
          </ul>
        </div>
      </div>
      <div className="border-t border-line-soft">
        <p className="container-page py-4 text-xs text-subtle">© {new Date().getFullYear()} First Resources Limited</p>
      </div>
    </footer>
  );
}
