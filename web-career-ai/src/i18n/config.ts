export const LOCALES = ["id", "en"] as const;
export type Locale = (typeof LOCALES)[number];
export const DEFAULT_LOCALE: Locale = "id";
export const LOCALE_COOKIE = "fr_lang";

export const LOCALE_LABEL: Record<Locale, string> = { en: "English", id: "Bahasa Indonesia" };

export function isLocale(v: unknown): v is Locale {
  return typeof v === "string" && (LOCALES as readonly string[]).includes(v);
}

/** Formatter tanggal per bahasa. Semua jam ditampilkan dalam WIB. */
export function makeFormat(locale: Locale) {
  const tag = locale === "id" ? "id-ID" : "en-GB";
  const tz = "Asia/Jakarta";
  const date = new Intl.DateTimeFormat(tag, { day: "numeric", month: "short", year: "numeric", timeZone: tz });
  const dayDate = new Intl.DateTimeFormat(tag, { weekday: "long", day: "numeric", month: "long", year: "numeric", timeZone: tz });
  const dateTime = new Intl.DateTimeFormat(tag, {
    weekday: "short",
    day: "numeric",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    timeZone: tz,
  });
  const time = new Intl.DateTimeFormat(tag, { hour: "2-digit", minute: "2-digit", timeZone: tz });
  const month = new Intl.DateTimeFormat(tag, { month: "short", year: "numeric", timeZone: "UTC" });
  const money = new Intl.NumberFormat(tag, { style: "currency", currency: "IDR", maximumFractionDigits: 0 });

  return {
    date: (iso: string) => date.format(new Date(iso)),
    dayDate: (iso: string) => dayDate.format(new Date(iso)),
    dateTime: (iso: string) => `${dateTime.format(new Date(iso))} WIB`,
    time: (iso: string) => time.format(new Date(iso)),
    /** Bulan `YYYY-MM`, mis. "Jan 2020". */
    month: (ym: string) => month.format(new Date(`${ym}-01T00:00:00Z`)),
    money: (n: number) => money.format(n),
    relativeDays(iso: string, now = new Date()) {
      const d = Math.floor((now.getTime() - new Date(iso).getTime()) / 86_400_000);
      if (locale === "id") {
        if (d <= 0) return "hari ini";
        if (d === 1) return "kemarin";
        if (d < 30) return `${d} hari lalu`;
      } else {
        if (d <= 0) return "today";
        if (d === 1) return "yesterday";
        if (d < 30) return `${d} days ago`;
      }
      return date.format(new Date(iso));
    },
  };
}
export type Format = ReturnType<typeof makeFormat>;
