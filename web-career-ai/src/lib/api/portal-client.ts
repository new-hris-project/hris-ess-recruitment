import "server-only";
import { CANDIDATE_LOGIN_API_URL, HRIS_API_URL, LOG_API } from "@/config/environment";
import { readBody } from "./crypto";

/**
 * Pemanggil API portal kandidat (Web B), selalu dari server dengan token kandidat dari cookie httpOnly:
 * - "portal": api-portal-recruitment `/portal/...` (`hrisApiUrl`)
 * - "login":  api-recruitment-login `/candidate/...` (`candidateLoginApiUrl`)
 * Body dikirim JSON biasa / multipart; respons sukses terenkripsi dan didekripsi di sini (lihat crypto.ts).
 */

export type ApiTarget = "portal" | "login";

/** Token tidak berlaku lagi (habis, logout di tempat lain, akun kedaluwarsa): sesi web harus diulang. */
export class SessionExpiredError extends Error {
  constructor() {
    super("Portal session expired.");
  }
}

/** Password masih sementara: API portal menolak semua permintaan sampai kandidat menggantinya. */
export class MustChangePasswordError extends Error {
  constructor() {
    super("Password must be changed first.");
  }
}

export type ApiResult<T> = { status: number; ok: boolean; data: T; message?: string; errors?: Record<string, string[]>; body: unknown };

function baseUrl(target: ApiTarget) {
  const url = target === "portal" ? HRIS_API_URL : CANDIDATE_LOGIN_API_URL;
  if (!url) throw new Error(`${target === "portal" ? "hrisApiUrl" : "candidateLoginApiUrl"} belum diisi di src/config/environment.ts (lihat docs/deployment.md).`);
  return url;
}

function log(method: string, target: ApiTarget, path: string) {
  if (LOG_API) console.log(`[${target === "portal" ? "HRIS" : "LOGIN"}] ${method} ${path}`);
}

type CallOptions = { method?: string; token?: string; json?: unknown; form?: FormData };

/** Satu panggilan API. 401 → SessionExpiredError, 403 must_change_password → MustChangePasswordError (bila memakai token). */
export async function apiCall<T = unknown>(target: ApiTarget, path: string, opts: CallOptions = {}): Promise<ApiResult<T>> {
  const method = opts.method ?? (opts.json !== undefined || opts.form ? "POST" : "GET");
  log(method, target, path);
  const headers: Record<string, string> = { Accept: "application/json" };
  if (opts.token) headers.Authorization = `Bearer ${opts.token}`;
  let body: BodyInit | undefined;
  if (opts.form) body = opts.form;
  else if (opts.json !== undefined) {
    headers["Content-Type"] = "application/json";
    body = JSON.stringify(opts.json);
  }

  const res = await fetch(`${baseUrl(target)}${path}`, { method, headers, body, cache: "no-store" });
  const parsed = readBody(await res.text()) as { success?: boolean; data?: unknown; message?: string; must_change_password?: boolean } | null;

  if (opts.token && res.status === 401) throw new SessionExpiredError();
  if (opts.token && res.status === 403 && parsed?.must_change_password) throw new MustChangePasswordError();

  const errors = res.status === 400 && parsed?.data && typeof parsed.data === "object" && !Array.isArray(parsed.data)
    ? (parsed.data as Record<string, string[]>)
    : undefined;
  return { status: res.status, ok: res.ok && parsed?.success !== false, data: (parsed?.data ?? null) as T, message: parsed?.message, errors, body: parsed };
}

/** Unduhan file (CV brief, dokumen, offer letter): respons mentah untuk diteruskan ke browser. */
export async function apiDownload(path: string, token: string): Promise<Response> {
  log("GET", "portal", path);
  const res = await fetch(`${baseUrl("portal")}${path}`, { headers: { Authorization: `Bearer ${token}` }, cache: "no-store" });
  if (res.status === 401) throw new SessionExpiredError();
  if (res.status === 403) throw new MustChangePasswordError();
  return res;
}
