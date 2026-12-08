import "server-only";
import { HRIS_API_URL, LOG_API } from "@/config/environment";
import type { Endpoint } from "./endpoints";

const log = (tag: string, endpoint: Endpoint) => {
  if (LOG_API) console.log(`[${tag}] ${endpoint.method} ${endpoint.path}`);
};

function baseUrl() {
  if (!HRIS_API_URL) throw new Error("hrisApiUrl belum diisi di src/config/environment.ts (lihat docs/deployment.md).");
  return HRIS_API_URL;
}

/** Masa cache data API publik (detik): semua data publik paling lama 5 menit tertinggal dari HRIS. */
export const PUBLIC_CACHE_SECONDS = 300;

/**
 * Pemanggil API api-portal-recruitment (`hrisApiUrl` di src/config/environment.ts). Berjalan di server, jadi
 * lognya (`logApi`) muncul di terminal `npm run dev`, bukan di DevTools browser.
 *
 * Mengembalikan `data` dari respons `{success, data}`, atau null untuk 404. Endpoint publik menjawab JSON biasa
 * (tidak dienkripsi). `revalidate` (detik) + `tags` mengaktifkan cache data Next.js.
 */
export async function hrisFetch<T>(
  endpoint: Endpoint,
  cache: { revalidate?: number; tags?: string[]; noStore?: boolean } = {},
): Promise<T | null> {
  const base = baseUrl();
  log("HRIS", endpoint);

  const { noStore, ...next } = cache;
  const res = await fetch(`${base}${endpoint.path}`, {
    method: endpoint.method,
    headers: { Accept: "application/json" },
    // noStore: selalu ambil data terbaru dari API, tanpa cache Next.js.
    ...(noStore ? { cache: "no-store" as const } : { next }),
  });
  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`HRIS ${endpoint.method} ${endpoint.path} → HTTP ${res.status}`);
  return ((await res.json()) as { data: T }).data;
}

/**
 * Kirim form multipart (mis. lamaran + CV) ke api-portal-recruitment. Mengembalikan status HTTP dan body JSON bila bisa dibaca:
 * respons error API berupa JSON biasa, respons sukses dienkripsi (cukup dibaca dari status 200).
 */
export async function hrisSubmit(endpoint: Endpoint, body: FormData): Promise<{ status: number; json: unknown }> {
  const base = baseUrl();
  log("HRIS", endpoint);

  const res = await fetch(`${base}${endpoint.path}`, { method: endpoint.method, headers: { Accept: "application/json" }, body, cache: "no-store" });
  const text = await res.text();
  let json: unknown = null;
  try {
    json = JSON.parse(text);
  } catch {
    // body terenkripsi (sukses) atau bukan JSON
  }
  return { status: res.status, json };
}
