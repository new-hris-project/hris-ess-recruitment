/** Jadwal (mis. interview): waktu ISO dengan zona, tatap muka (alamat) atau online (link meeting). */
export type Schedule = {
  start: string;
  end: string;
  mode: "ONSITE" | "ONLINE";
  location: string;
};

const stamp = (iso: string) =>
  new Date(iso).toISOString().replace(/[-:]/g, "").replace(/\.\d{3}/, "");

const esc = (s: string) => s.replace(/\\/g, "\\\\").replace(/\n/g, "\\n").replace(/[,;]/g, (m) => `\\${m}`);

/** File undangan kalender (RFC 5545) — bisa dibuka Google Calendar, Outlook, iOS. */
export function buildIcs(opts: {
  uid: string;
  title: string;
  description: string;
  schedule: Schedule;
}) {
  const { schedule: s } = opts;
  return [
    "BEGIN:VCALENDAR",
    "VERSION:2.0",
    "PRODID:-//First Resources//Web Career//ID",
    "CALSCALE:GREGORIAN",
    "METHOD:PUBLISH",
    "BEGIN:VEVENT",
    `UID:${opts.uid}@career.first-resources`,
    `DTSTAMP:${stamp(new Date().toISOString())}`,
    `DTSTART:${stamp(s.start)}`,
    `DTEND:${stamp(s.end)}`,
    `SUMMARY:${esc(opts.title)}`,
    `DESCRIPTION:${esc(opts.description)}`,
    `LOCATION:${esc(s.location)}`,
    s.mode === "ONLINE" && /^https?:/.test(s.location) ? `URL:${s.location}` : "",
    "BEGIN:VALARM",
    "TRIGGER:-PT1H",
    "ACTION:DISPLAY",
    `DESCRIPTION:${esc(opts.title)}`,
    "END:VALARM",
    "END:VEVENT",
    "END:VCALENDAR",
  ]
    .filter(Boolean)
    .join("\r\n");
}
