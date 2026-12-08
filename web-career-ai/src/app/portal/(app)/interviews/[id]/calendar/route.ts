import { buildIcs } from "@/lib/ics";
import { wib } from "@/lib/format";
import { getStatus } from "@/lib/services/portal";
import { getI18n } from "@/i18n/server";

/** Undangan kalender (.ics) untuk satu interview kandidat ini. Interview tanpa jam selesai dianggap 1 jam. */
export async function GET(_: Request, { params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const [me, { t }] = await Promise.all([getStatus(), getI18n()]);
  const interview = me.interviews.find((i) => String(i.id) === id);
  if (!interview?.waktu_mulai) return new Response("Not found", { status: 404 });

  const start = wib(interview.waktu_mulai);
  const end = interview.waktu_selesai ? wib(interview.waktu_selesai) : new Date(new Date(start).getTime() + 3600_000).toISOString();
  const job = me.lowongan?.posisi?.nama ?? "";
  const online = interview.mode === "online";
  const ics = buildIcs({
    uid: `interview-${interview.id}`,
    title: `${t.portal.overview.interview} — ${job} · First Resources`,
    description: [job, me.lowongan?.lokasi?.nama].filter(Boolean).join(" · "),
    schedule: { start, end, mode: online ? "ONLINE" : "ONSITE", location: (online ? interview.link : interview.lokasi) ?? "" },
  });

  return new Response(ics, {
    headers: {
      "Content-Type": "text/calendar; charset=utf-8",
      "Content-Disposition": `attachment; filename="interview-${interview.id}.ics"`,
      "Cache-Control": "private, no-store",
    },
  });
}
