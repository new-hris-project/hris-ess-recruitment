import { ImageResponse } from "next/og";
import { getJobBySlug } from "@/lib/services/jobs";
import { dictionaries } from "@/i18n/dictionaries";

// Gambar preview statis, memakai bahasa default (English).
const t = dictionaries.en;

export const alt = "First Resources job opening";
export const size = { width: 1200, height: 630 };
export const contentType = "image/png";

/** Gambar preview saat link lowongan dibagikan ke WhatsApp/LinkedIn. */
export default async function Image({ params }: { params: Promise<{ slug: string }> }) {
  const job = await getJobBySlug((await params).slug);
  const fronds = Array.from({ length: 9 }, (_, i) => {
    const k = i / 8;
    return `M0 630 Q${30 + k * 160} ${260 + k * 260} ${60 + k * 560} ${40 + Math.pow(k, 1.6) * 470}`;
  });

  return new ImageResponse(
    (
      <div style={{ width: "100%", height: "100%", display: "flex", background: "#09444c", color: "white", position: "relative" }}>
        <svg width="620" height="630" viewBox="0 0 620 630" style={{ position: "absolute", right: 0, bottom: 0 }}>
          {fronds.map((d, i) => (
            <path key={i} d={d} stroke="#5aa735" strokeWidth={i % 3 === 0 ? 18 : 10} strokeLinecap="round" fill="none" opacity={0.35 + (i % 4) * 0.15} transform="translate(620 0) scale(-1 1)" />
          ))}
        </svg>
        <div style={{ display: "flex", flexDirection: "column", justifyContent: "space-between", padding: "72px 80px", width: "100%" }}>
          <div style={{ display: "flex", fontSize: 26, letterSpacing: 6, color: "#b9d5d8", textTransform: "uppercase" }}>
            First Resources · {t.brand.careers}
          </div>
          <div style={{ display: "flex", flexDirection: "column", maxWidth: 760 }}>
            <div style={{ display: "flex", fontSize: 28, color: "#5aa735", fontWeight: 700 }}>{job?.department ?? t.nav.jobs}</div>
            <div style={{ display: "flex", fontSize: 76, fontWeight: 700, lineHeight: 1.05, marginTop: 12 }}>{job?.title ?? t.meta.siteTitle}</div>
            {job && (
              <div style={{ display: "flex", fontSize: 30, color: "#dcebec", marginTop: 24 }}>
                {[job.location, job.employmentType && t.employment[job.employmentType]].filter(Boolean).join(" · ")}
              </div>
            )}
          </div>
        </div>
      </div>
    ),
    size,
  );
}
