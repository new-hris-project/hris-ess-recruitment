import type { NextConfig } from "next";

// Environment situs, dipilih script (`package:dev|prod`, `build:dev|prod`); tanpa script: `next dev` → development,
// `next build` / `next start` → production. Ditanam ke kode saat build, jadi server tidak perlu env APP_ENV.
const appEnv = process.env.APP_ENV || (process.env.NODE_ENV === "development" ? "development" : "production");

const nextConfig: NextConfig = {
  // Dibaca src/config/environment.ts untuk memilih EnvironmentDev / EnvironmentProd.
  env: { APP_ENV: appEnv },
  // Build development & production dipisah foldernya (diatur scripts/next-env.mjs).
  distDir: process.env.NEXT_DIST_DIR || ".next",
  // Hanya saat `npm run package:*` (scripts/package.mjs): hasil build mandiri (server.js + node_modules secukupnya).
  // `images.unoptimized`: paket dibangun di Windows, sedangkan server Linux — binary `sharp` (pengoptimal gambar) tidak cocok.
  ...(process.env.NEXT_STANDALONE === "1" && { output: "standalone" as const, outputFileTracingRoot: process.cwd(), images: { unoptimized: true } }),
  // File dikirim lewat server action (batas bawaan 1 MB): CV 2 MB, dokumen 5 MB, jawaban tes ZIP 20 MB.
  experimental: { serverActions: { bodySizeLimit: "21mb" } },
  // Tanpa badge "N" Next.js di pojok layar saat development (juga dibuka oleh penguji / kandidat di server dev).
  // Error tetap tercatat di terminal `npm run dev` dan .next/dev/logs.
  devIndicators: false,
  // Header keamanan dasar. CSP sengaja belum dipasang: butuh nonce untuk script Next.js
  // dan perlu disesuaikan dengan domain HRIS/storage saat integrasi.
  headers() {
    const security = [
      { key: "X-Frame-Options", value: "DENY" },
      { key: "X-Content-Type-Options", value: "nosniff" },
      { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
      { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=()" },
    ];
    if (appEnv === "production") {
      security.push({ key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" });
    }
    return [{ source: "/:path*", headers: security }];
  },
};

export default nextConfig;
