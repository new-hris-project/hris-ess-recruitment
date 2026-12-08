"use client";

import { createContext, useContext, useMemo, type ReactNode } from "react";
import { DEFAULT_LOCALE, makeFormat, type Locale } from "./config";
import { dictionaries } from "./dictionaries";

const LocaleContext = createContext<Locale>(DEFAULT_LOCALE);

/**
 * Hanya `locale` yang dikirim dari server; dictionary di-import langsung di
 * client karena berisi fungsi (tidak bisa diserialisasi sebagai props).
 */
export function I18nProvider({ locale, children }: { locale: Locale; children: ReactNode }) {
  return <LocaleContext.Provider value={locale}>{children}</LocaleContext.Provider>;
}

export function useI18n() {
  const locale = useContext(LocaleContext);
  return useMemo(() => ({ locale, t: dictionaries[locale], f: makeFormat(locale) }), [locale]);
}
