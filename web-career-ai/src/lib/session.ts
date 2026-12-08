import "server-only";
import { cookies } from "next/headers";
import { COOKIE_SECURE } from "@/config/environment";

/**
 * Sesi portal kandidat (Web B): token login dari api-recruitment-login ("id|token") disimpan di cookie httpOnly dan
 * diteruskan Next.js sebagai Bearer ke API. Browser tidak pernah memegang token secara langsung.
 * Web A (lowongan & lamaran tamu) tidak memakai sesi.
 */
export const SESSION_COOKIE = "fr_session";
/** Cookie non-httpOnly yang hanya menandai "sudah login" (pengecekan optimistis di proxy). */
export const ROLE_HINT_COOKIE = "fr_role";
/**
 * Penanda bahwa browser ini pernah login ke portal. Tidak dihapus saat logout dan tidak
 * memberi akses apa pun — hanya membedakan kandidat yang sesinya habis (diarahkan ke login)
 * dari tamu yang mencoba membuka path portal (dapat 404). Lihat proxy.ts.
 */
export const PORTAL_HINT_COOKIE = "fr_portal";
/** Notifikasi dibaca sampai waktu ini ("Y-m-d H:i:s" WIB) — status baca disimpan di browser, API tidak menyimpannya. */
export const NOTIF_SEEN_COOKIE = "fr_notif_seen";

/** Notifikasi yang lebih baru dari tanda "dibaca" di browser ini. */
export async function notificationsSeenAt(): Promise<string> {
  return (await cookies()).get(NOTIF_SEEN_COOKIE)?.value ?? "";
}

export type Session = {
  type: "candidate";
  /** Bearer untuk API portal & layanan login. */
  token: string;
  /** Waktu token habis (dari login), ISO lokal "Y-m-d H:i:s". */
  expiresAt: string;
  /** Password masih yang dikirim sistem: kandidat wajib menggantinya sebelum membuka portal. */
  mustChangePassword: boolean;
  name: string;
  email: string;
};

export async function getSession(): Promise<Session | null> {
  const raw = (await cookies()).get(SESSION_COOKIE)?.value;
  if (!raw) return null;
  try {
    const s = JSON.parse(Buffer.from(raw, "base64url").toString()) as Session;
    return s?.token && s.type === "candidate" ? s : null;
  } catch {
    return null;
  }
}

/** Hanya di server action / route handler (cookie tidak bisa diubah saat render). */
export async function setSession(s: Session) {
  const jar = await cookies();
  // cookie berakhir bersama token (maks. 24 jam); jam API = WIB
  const until = new Date(`${s.expiresAt.replace(" ", "T")}+07:00`).getTime();
  const maxAge = Math.max(60, Math.floor((until - Date.now()) / 1000));
  const opts = { path: "/", sameSite: "lax" as const, secure: COOKIE_SECURE, maxAge };
  jar.set(SESSION_COOKIE, Buffer.from(JSON.stringify(s)).toString("base64url"), { ...opts, httpOnly: true });
  jar.set(ROLE_HINT_COOKIE, s.type, opts);
  jar.set(PORTAL_HINT_COOKIE, "1", { ...opts, httpOnly: true, maxAge: 60 * 60 * 24 * 180 });
}

/** Browser ini pernah login ke portal (lihat PORTAL_HINT_COOKIE). */
export async function isKnownPortalUser() {
  return (await cookies()).has(PORTAL_HINT_COOKIE);
}

export async function clearSession() {
  const jar = await cookies();
  jar.delete(SESSION_COOKIE);
  jar.delete(ROLE_HINT_COOKIE);
}
