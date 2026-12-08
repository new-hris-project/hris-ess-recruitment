// Formatter tanggal/uang yang bergantung bahasa ada di src/i18n/config.ts (makeFormat).

export function daysUntil(iso: string, now = new Date()) {
  const ms = new Date(iso).getTime() - now.getTime();
  return Math.ceil(ms / 86_400_000);
}

/** Waktu dari API Laravel ("Y-m-d H:i:s", WIB) → ISO dengan zona, untuk formatter tanggal. Tanggal saja dibiarkan. */
export function wib(value: string) {
  return value.includes(" ") ? `${value.replace(" ", "T")}+07:00` : value;
}

/** Waktu dari API (WIB) sudah lewat. */
export function isPast(value: string) {
  return new Date(wib(value)).getTime() < Date.now();
}

export function cn(...parts: (string | false | null | undefined)[]) {
  return parts.filter(Boolean).join(" ");
}

export function initials(name: string) {
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() ?? "")
    .join("");
}

/** Hanya izinkan redirect ke path internal (cegah open redirect). */
export function safePath(next: unknown, fallback = "/portal") {
  return typeof next === "string" && next.startsWith("/") && !next.startsWith("//") && !next.startsWith("/\\")
    ? next
    : fallback;
}
