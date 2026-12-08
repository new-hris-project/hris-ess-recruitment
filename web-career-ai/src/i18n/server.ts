import "server-only";
import { cookies } from "next/headers";
import { DEFAULT_LOCALE, LOCALE_COOKIE, isLocale, makeFormat, type Locale } from "./config";
import { dictionaries } from "./dictionaries";

/** Bahasa aktif dari cookie; default Bahasa Indonesia. */
export async function getLocale(): Promise<Locale> {
  const v = (await cookies()).get(LOCALE_COOKIE)?.value;
  return isLocale(v) ? v : DEFAULT_LOCALE;
}

/**
 * `t` = dictionary, `f` = formatter tanggal/uang sesuai bahasa.
 * Berikan `locale` untuk memaksa bahasa tertentu (mis. email selalu Bahasa Indonesia).
 */
export async function getI18n(locale?: Locale) {
  const l = locale ?? (await getLocale());
  return { locale: l, t: dictionaries[l], f: makeFormat(l) };
}
