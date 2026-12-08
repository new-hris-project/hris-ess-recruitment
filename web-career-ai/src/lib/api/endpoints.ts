/**
 * Daftar endpoint API HRIS yang dipakai Web Career — satu-satunya tempat URL API ditulis
 * (padanan file konstanta endpoint di web-hris).
 *
 * Semua endpoint di sini publik dan TERSAMBUNG ke api-portal-recruitment (hrisFetch / hrisSubmit, lihat client.ts).
 * Portal kandidat (Web B, dengan token) memakai lib/services/portal.ts dan lib/api/portal-client.ts.
 *
 * Cara membaca: cari pemakaian `ENDPOINTS.xxx` untuk tahu modul mana memanggil endpoint apa,
 * atau sebaliknya buka service sebuah modul untuk melihat endpoint yang dipakainya.
 */

export type HttpMethod = "GET" | "POST";
export type Endpoint = { method: HttpMethod; path: string };

const get = (path: string): Endpoint => ({ method: "GET", path });
const post = (path: string): Endpoint => ({ method: "POST", path });

export const ENDPOINTS = {
  /**
   * Web A — lowongan publik (dari PTK yang diposting). TERSAMBUNG ke api-portal-recruitment (publik, tanpa token,
   * JSON biasa). Service: lib/services/jobs.ts
   */
  jobs: {
    /** Lowongan yang sedang dibuka hari ini, terbaru dulu, tanpa paging. */
    list: get("/jobs"),
    /** Satu lowongan per Job ID (JOB-0001), juga yang sudah ditutup; 404 bila tidak ada / tidak boleh tampil. */
    detail: (jobId: string) => get(`/jobs/${encodeURIComponent(jobId)}`),
  },

  /** Web A — lamaran tamu (Candidate Profile Form + CV, multipart). TERSAMBUNG, publik. Service: lib/services/apply.ts */
  applications: {
    submit: post("/apply"),
  },

  /** Master untuk form publik. TERSAMBUNG, publik, JSON biasa. Service: lib/services/masters.ts */
  masters: {
    /** Provinsi Indonesia untuk pilihan domisili: [{kode, nama}]. */
    provinces: get("/provinsi"),
    /** Pilihan "Dari mana kamu tahu lowongan ini?" (Source Info): [{kode, nama}], sudah urut. */
    sourceInfo: get("/source-info"),
    /** Posisi terakhir (posisi aktif hr_master yang namanya mengandung teks, urut nama, maks. 30): [{kode, nama}]. */
    positions: (search: string) => get(`/posisi?search=${encodeURIComponent(search)}`),
  },
} as const;
