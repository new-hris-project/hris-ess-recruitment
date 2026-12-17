import "server-only";
import { cache } from "react";
import { redirect } from "next/navigation";
import { apiCall, apiDownload, MustChangePasswordError, SessionExpiredError, type ApiResult } from "../api/portal-client";
import { getSession, type Session } from "../session";
import type {
  DocumentRequest,
  PortalMasters,
  PortalMcu,
  PortalNotification,
  PortalCnb,
  PortalOffering,
  PortalProcess,
  PortalProfile,
  PortalStatus,
  Ref,
  TechnicalTest,
} from "../portal-types";

/**
 * Service portal kandidat (Web B) — api-portal-recruitment `/portal/...` dan api-recruitment-login `/candidate/...`.
 * Semua panggilan berjalan di server dengan token dari cookie sesi (lihat session.ts).
 */

// ---------------------------------------------------------------------------------------------------------------
// Login service (tanpa sesi portal yang lengkap)

type LoginData = {
  token: string;
  expires_at: string;
  must_change_password: boolean;
  candidate: { kode: string; nama_depan: string; nama_belakang: string | null; status_rekrutmen: string } | null;
};

export async function login(email: string, password: string): Promise<{ ok: true; session: Session } | { ok: false; error: "invalidCredentials" | "tooManyAttempts" }> {
  const res = await apiCall<LoginData>("login", "/candidate/login", { json: { email, password } });
  if (res.status === 429) return { ok: false, error: "tooManyAttempts" };
  if (!res.ok || !res.data?.token) return { ok: false, error: "invalidCredentials" };
  const c = res.data.candidate;
  return {
    ok: true,
    session: {
      type: "candidate",
      token: res.data.token,
      expiresAt: res.data.expires_at,
      mustChangePassword: res.data.must_change_password,
      name: [c?.nama_depan, c?.nama_belakang].filter(Boolean).join(" "),
      email: email.trim().toLowerCase(),
    },
  };
}

export async function logout(token: string) {
  try {
    await apiCall("login", "/candidate/logout", { method: "POST", token });
  } catch {
    // token sudah tidak berlaku: sesi web tetap dihapus pemanggil
  }
}

/** 400 = password lama salah atau aturan password baru tidak terpenuhi (pesan di `errors`). */
export async function changePassword(token: string, oldPassword: string, newPassword: string) {
  return apiCall("login", "/candidate/change-password", {
    token,
    json: { old_password: oldPassword, new_password: newPassword, new_password_confirmation: newPassword },
  });
}

/** Selalu dijawab sama oleh API (tidak membocorkan email terdaftar). */
export async function forgotPassword(email: string) {
  await apiCall("login", "/candidate/forgot-password", { json: { email } });
}

/** 400 = link tidak berlaku lagi (salah, sudah dipakai, atau kedaluwarsa). */
export async function resetPassword(resetToken: string, newPassword: string) {
  return apiCall("login", "/candidate/reset-password", {
    json: { token: resetToken, new_password: newPassword, new_password_confirmation: newPassword },
  });
}

// ---------------------------------------------------------------------------------------------------------------
// Portal (butuh sesi)

/** Sesi kandidat untuk halaman portal; tanpa sesi → login, password sementara → wajib ganti dulu. */
export async function requirePortalSession(): Promise<Session> {
  const s = await getSession();
  if (!s) redirect("/portal/login");
  if (s.mustChangePassword) redirect("/portal/change-password");
  return s;
}

/** Panggilan API portal dengan token sesi. Token tidak berlaku → login ulang; password sementara → halaman ganti password. */
export async function portalCall<T = unknown>(path: string, opts: { method?: string; json?: unknown; form?: FormData } = {}): Promise<ApiResult<T>> {
  const s = await requirePortalSession();
  try {
    return await apiCall<T>("portal", path, { ...opts, token: s.token });
  } catch (e) {
    if (e instanceof SessionExpiredError) redirect("/portal/login?expired=1");
    if (e instanceof MustChangePasswordError) redirect("/portal/change-password");
    throw e;
  }
}

async function read<T>(path: string): Promise<T> {
  const res = await portalCall<T>(path);
  if (!res.ok) throw new Error(`GET ${path} → HTTP ${res.status}`);
  return res.data;
}

// cache(): layout dan halaman memakai data yang sama dalam satu permintaan, API cukup dipanggil sekali
export const getStatus = cache(() => read<PortalStatus>("/portal/status"));
export const getProfile = cache(() => read<PortalProfile>("/portal"));
/** Tahap, langkah, dan form kandidat: satu-satunya sumber posisi kandidat dalam proses rekrutmen. */
export const getProcess = cache(() => read<PortalProcess>("/portal/process"));
/** Teman, Atasan, Rekan kerja (mst_hubungan): bukan keluarga. */
const NOT_FAMILY = ["HB08", "HB09", "HB10"];
/** Nama hubungan kontak darurat yang diterima HRIS; cadangan bila API belum mengirim `hubungan_darurat`. */
const EMERGENCY_RELATIONS = ["ayah", "ibu", "suami", "istri", "anak"];
export const getMasters = cache(async () => {
  const m = await read<PortalMasters>("/portal/masters");
  // provinsi: API lama belum mengirimnya
  return { ...m, provinsi: m.provinsi ?? [], hubungan_darurat: m.hubungan_darurat ?? m.hubungan.filter((r) => EMERGENCY_RELATIONS.includes(r.nama.toLowerCase())), hubungan_keluarga: m.hubungan.filter((r) => !NOT_FAMILY.includes(r.kode)) };
});
export const getNotifications = cache(() => read<PortalNotification[]>("/portal/notifications"));
export const getTechnicalTests = () => read<TechnicalTest[]>("/portal/technical-tests");
export const getDocumentRequests = () => read<DocumentRequest[]>("/portal/document-administrations");
export const getMcus = () => read<PortalMcu[]>("/portal/mcus");

/**
 * Kota / kecamatan / institusi: cari dengan nama, ambil satu dengan kode (untuk menampilkan nilai tersimpan), atau semua kota
 * satu provinsi (`provinsi`) / semua kecamatan satu kota (`kota`, wajib untuk kecamatan kecuali dengan `kode`).
 */
export async function searchMaster(
  list: "kota" | "kecamatan" | "institusi",
  query: { search?: string; kode?: string; provinsi?: string; kota?: string },
) {
  const qs = new URLSearchParams(Object.entries(query).filter(([, v]) => v) as [string, string][]);
  return read<Ref[]>(`/portal/masters/${list}?${qs}`);
}

/** Form C&B kandidat (GET /portal/cnb); null bila proses tidak punya form C&B (404). */
export const getCnb = cache(async (): Promise<PortalCnb | null> => {
  const res = await portalCall<PortalCnb>("/portal/cnb");
  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`GET /portal/cnb → HTTP ${res.status}`);
  return res.data;
});

/** Offering terbaru yang tidak dibatalkan, atau null bila belum ada (404). */
export const getOffering = cache(async (): Promise<PortalOffering | null> => {
  const res = await portalCall<PortalOffering>("/portal/offering");
  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`GET /portal/offering → HTTP ${res.status}`);
  return res.data;
});

/** Unduhan file milik kandidat (brief tes, dokumennya sendiri, offer letter), diteruskan apa adanya ke browser. */
export async function portalDownload(path: string): Promise<Response> {
  const s = await getSession();
  if (!s || s.mustChangePassword) return new Response("Unauthorized", { status: 401 });
  try {
    return await apiDownload(path, s.token);
  } catch {
    return new Response("Unauthorized", { status: 401 });
  }
}
