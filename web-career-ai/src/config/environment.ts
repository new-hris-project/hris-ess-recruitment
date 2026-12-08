/**
 * Konfigurasi per environment (setara lib/config/environment.dart di web-hris). Di-commit: hanya alamat, tanpa rahasia.
 *
 * - APP_ENV ditanam saat build (next.config.ts): `npm run dev` / `package:dev` / `build:dev` → development,
 *   `package:prod` / `build:prod` / `npm run build` → production.
 * - Rahasia (APP_SALT, REVALIDATE_SECRET) TIDAK di sini: di PC pakai `.env.local`, di server pakai Environment
 *   variables cPanel (lihat docs/deployment.md).
 * - Darurat: environment variable HRIS_API_URL / CANDIDATE_LOGIN_API_URL / LOG_HRIS_API di server menimpa nilai di
 *   bawah tanpa build ulang. Situs URL ditanam saat build, jadi ganti = build ulang.
 */
const domainDev = "example.invalid";

export const EnvironmentDev = {
  siteUrl: `https://career.${domainDev}`,
  hrisApiUrl: `https://api.${domainDev}/api-portal-recruitment/public/api`,
  candidateLoginApiUrl: `https://api.${domainDev}/api-recruitment-login/public/api`,
  logApi: true,
};

export const EnvironmentProd = {
  siteUrl: "http://192.0.2.10:8084",
  hrisApiUrl: "http://192.0.2.10:8084/api",
  candidateLoginApiUrl: "http://192.0.2.10:8085/api",
  logApi: false,
};

/** "development" (server dev / testing, tidak di-index mesin pencari) atau "production" (situs resmi). */
export const APP_ENV: "development" | "production" = process.env.APP_ENV === "production" ? "production" : "development";

export const IS_PRODUCTION = APP_ENV === "production";

const current = IS_PRODUCTION ? EnvironmentProd : EnvironmentDev;

/** URL publik situs, tanpa garis miring di ujung. Dipakai untuk sitemap, JSON-LD, link di file kalender. */
export const SITE_URL = (current.siteUrl || "http://localhost:3000").replace(/\/$/, "");

/**
 * Cookie sesi diberi flag `secure` hanya bila situs benar-benar di-https-kan. Browser tidak menyimpan cookie
 * `secure` dari halaman http (kecuali localhost), jadi situs yang masih http (mis. IP internal) tidak bisa login.
 * Otomatis ikut `siteUrl`: ganti ke https di environment.ts = cookie kembali secure.
 */
export const COOKIE_SECURE = process.env.NODE_ENV === "production" && SITE_URL.startsWith("https://");

/** Base URL api-portal-recruitment (lowongan, lamaran, portal kandidat). */
export const HRIS_API_URL = (process.env.HRIS_API_URL || current.hrisApiUrl).replace(/\/$/, "");

/** Base URL api-recruitment-login (login, ganti / lupa password kandidat). */
export const CANDIDATE_LOGIN_API_URL = (process.env.CANDIDATE_LOGIN_API_URL || current.candidateLoginApiUrl).replace(/\/$/, "");

/** true = setiap panggilan API dicatat di terminal / log server, mis. `[HRIS] GET /jobs`. */
export const LOG_API = process.env.LOG_HRIS_API ? process.env.LOG_HRIS_API === "true" : current.logApi;
