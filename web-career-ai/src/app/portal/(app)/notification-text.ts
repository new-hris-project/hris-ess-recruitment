import type { Dict } from "@/i18n/dictionaries";
import type { PortalNotification } from "@/lib/portal-types";

/** Teks notifikasi dari jenis riwayat (GET /portal/notifications), sesuai bahasa yang dipilih kandidat. */
export function notificationText(n: PortalNotification, t: Dict): string {
  const nt = t.portal.notifications;
  if (n.aksi === "status_changed" && n.ke && nt.statusTo[n.ke]) return nt.statusTo[n.ke];
  return nt.text[n.aksi] ?? nt.other;
}
