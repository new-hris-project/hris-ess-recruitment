import "server-only";
import { ENDPOINTS } from "../api/endpoints";
import { hrisFetch, PUBLIC_CACHE_SECONDS } from "../api/client";

export type Province = { kode: string; nama: string };

/** Provinsi Indonesia untuk pilihan domisili di form lamaran (GET /provinsi). Cache 5 menit. */
export async function listProvinces(): Promise<Province[]> {
  return (await hrisFetch<Province[]>(ENDPOINTS.masters.provinces, { revalidate: PUBLIC_CACHE_SECONDS, tags: ["provinces"] })) ?? [];
}

export type SourceInfo = { kode: string; nama: string };

export const SOURCE_INFO_TAG = "source-info";

/**
 * Pilihan Source Info di form lamaran (GET /source-info), sudah urut dari API: jangan diurutkan atau di-hardcode, HR bisa
 * mengubah daftarnya. Cache 5 menit; dibuang lebih cepat bila POST /apply menolak kode yang sudah tidak ditawarkan.
 */
export async function listSourceInfo(): Promise<SourceInfo[]> {
  return (await hrisFetch<SourceInfo[]>(ENDPOINTS.masters.sourceInfo, { revalidate: PUBLIC_CACHE_SECONDS, tags: [SOURCE_INFO_TAG] })) ?? [];
}

export type Position = { kode: string; nama: string };

/** Cari posisi untuk isian "Posisi terakhir" di form lamaran (GET /posisi?search=); daftarnya ±800 baris, jadi dicari, tidak dimuat semua. */
export async function searchPositions(search: string): Promise<Position[]> {
  return (await hrisFetch<Position[]>(ENDPOINTS.masters.positions(search), { revalidate: PUBLIC_CACHE_SECONDS, tags: ["positions"] })) ?? [];
}
