import type { Metadata } from "next";
import { CalendarDays, FileText, MapPin, Phone } from "lucide-react";
import { getMcus } from "@/lib/services/portal";
import { Badge, BackLink, EmptyState, PageHeader, Panel, PanelHeader } from "@/components/ui";
import { wib } from "@/lib/format";
import { getI18n } from "@/i18n/server";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.mcu.metaTitle };
}

/**
 * Medical check-up (GET /portal/mcus): jadwal, klinik, dan surat pengantar MCU (PDF yang sama dengan yang dibuat HR, dibuka
 * lewat /portal/files). Hasil pemeriksaan tidak pernah ditampilkan.
 */
export default async function McuPage() {
  const [{ t, f }, mcus] = await Promise.all([getI18n(), getMcus()]);
  const m = t.portal.mcu;

  return (
    <div className="space-y-6">
      <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
      <PageHeader title={m.title} description={m.intro} />
      {mcus.length === 0 ? (
        <Panel>
          <EmptyState title={m.none} body={m.intro} />
        </Panel>
      ) : (
        mcus.map((mcu) => (
          <Panel key={mcu.id}>
            <PanelHeader
              title={mcu.lab?.nama ?? m.clinic}
              action={<Badge tone={mcu.status === "scheduled" ? "info" : mcu.status === "done" ? "ok" : "neutral"}>{m.status[mcu.status]}</Badge>}
            />
            <div className="space-y-2.5 px-5 py-4 text-sm text-secondary">
              {mcu.tanggal && (
                <p className="flex items-start gap-2 font-semibold text-heading">
                  <CalendarDays aria-hidden className="mt-0.5 size-4 shrink-0 text-palm-700" /> {f.dateTime(wib(mcu.tanggal))}
                </p>
              )}
              {(mcu.alamat || mcu.lab?.alamat) && (
                <p className="flex items-start gap-2">
                  <MapPin aria-hidden className="mt-0.5 size-4 shrink-0" /> <span>
                    {mcu.lab?.alamat || mcu.alamat}
                    {mcu.lab?.alamat && mcu.alamat && <span className="block">{mcu.alamat}</span>}
                  </span>
                </p>
              )}
              {mcu.lab?.telp && (
                <p className="flex items-start gap-2">
                  <Phone aria-hidden className="mt-0.5 size-4 shrink-0" /> {mcu.lab.telp}
                </p>
              )}
              {mcu.has_letter && mcu.status !== "cancelled" && (
                <a
                  href={`/portal/files/mcus/${mcu.id}/letter`}
                  target="_blank"
                  rel="noopener"
                  className="inline-flex items-center gap-2 font-semibold text-teal-900 hover:underline"
                >
                  <FileText aria-hidden className="size-4" /> {m.letter}
                </a>
              )}
            </div>
          </Panel>
        ))
      )}
    </div>
  );
}
