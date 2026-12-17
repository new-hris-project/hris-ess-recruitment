import "server-only";
import { ENDPOINTS } from "../api/endpoints";
import { HRIS_API_URL } from "@/config/environment";
import { hrisFetch } from "../api/client";
import type { EmploymentType, Job } from "../types";

/**
 * Service lowongan — tersambung ke api-portal-recruitment:
 *   GET /jobs           lowongan yang sedang dibuka (halaman depan, /jobs, sitemap)
 *   GET /jobs/{jobId}   satu lowongan, juga yang sudah ditutup (detail, lamar, OG image)
 * Respons di-cache 1 menit; webhook /api/revalidate dari HRIS memperbaruinya seketika saat lowongan berubah.
 */

export type JobFilters = {
  q?: string;
  department?: string;
  location?: string;
  type?: EmploymentType;
};

/** Bentuk satu lowongan dari API (PublicJobController). */
type ApiJob = {
  job_id: string;
  kode_talent_request: string;
  posisi: { kode: string; nama: string } | null;
  department: { kode: string; nama: string } | null;
  lokasi: {
    kode: string;
    nama: string;
    grup: { kode: string; nama: string } | null;
    kota: { kode: string; nama: string } | null;
    provinsi: { kode: string; nama: string } | null;
  } | null;
  perusahaan: { kode: string; nama: string } | null;
  group_company: { kode: string; nama: string } | null;
  business_unit: { kode: string; nama: string } | null;
  /** check_so false = di luar anggaran struktur (magang), apa pun kodenya. */
  tipe_karyawan: { kode: string; nama: string; check_so?: boolean | null } | null;
  durasi_bulan: number | null;
  jumlah_kebutuhan: number;
  tanggal_posting: string;
  tanggal_nonaktif: string;
  aktif: boolean;
  deskripsi: string | null;
  kualifikasi: {
    pendidikan_minimum: string | null;
    jurusan: string | null;
    pengalaman_minimum_tahun: number | null;
    kompetensi_wajib: string | null;
    kompetensi_tambahan: string | null;
    bahasa: { bahasa: string; level_tertulis: string | null; level_lisan: string | null }[];
  };
};

// 1 menit (UAT 56: lowongan baru sempat tidak tampil); HRIS juga memanggil /api/revalidate saat lowongan berubah
const CACHE = { revalidate: 60, tags: ["jobs"] };

/** Kode mst_tipe_karyawan → tipe di web. */
export const EMPLOYMENT: Partial<Record<string, EmploymentType>> = { PMN: "FULL_TIME", CON: "CONTRACT", MHS: "INTERNSHIP", TRN: "TRAINEE" };

const slugify = (s: string) =>
  s
    .toLowerCase()
    .normalize("NFKD")
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");

/** Slug = judul + lokasi + Job ID, mis. `recruiter-corporate-office-job-0065`; Job ID di akhir dipakai untuk mencari. */
const jobIdFromSlug = (slug: string) => /(job-\d+)$/i.exec(slug)?.[1].toUpperCase() ?? null;

/** Teks bebas dari HRIS → daftar butir: satu baris satu butir, tanpa penanda "-", "•", "1." dan tanpa judul "...:". */
const lines = (text: string | null | undefined) =>
  (text ?? "")
    .split(/\r?\n/)
    .map((l) => l.trim().replace(/^([-•*·]|\d+[.)])\s*/, "").trim())
    .filter((l) => l && !l.endsWith(":"));

function toJob(a: ApiJob): Job {
  const title = a.posisi?.nama ?? a.job_id;
  // "Corporate Office, Jakarta": nama lokasi + kota (mst_lokasi.kode_kota → mst_kota)
  const location = [a.lokasi?.nama, a.lokasi?.kota?.nama].filter(Boolean).join(", ");
  // deskripsi iklan: baris pertama = ringkasan, sisanya = tugas & tanggung jawab
  const [summary = "", ...responsibilities] = lines(a.deskripsi);
  const k = a.kualifikasi;

  return {
    id: a.job_id,
    slug: [slugify(title), slugify(a.lokasi?.nama ?? ""), a.job_id.toLowerCase()].filter(Boolean).join("-"),
    ptkNo: a.kode_talent_request,
    title,
    groupCompany: a.group_company?.nama ?? a.perusahaan?.nama ?? "",
    businessUnit: a.business_unit?.nama ?? "",
    department: a.department?.nama ?? "",
    location,
    region: location,
    city: a.lokasi?.kota?.nama,
    province: a.lokasi?.provinsi?.nama,
    employmentType: a.tipe_karyawan ? (a.tipe_karyawan.check_so === false ? "INTERNSHIP" : EMPLOYMENT[a.tipe_karyawan.kode]) : undefined,
    durationMonths: a.durasi_bulan ?? undefined,
    summary,
    responsibilities,
    qualifications: lines(k.kompetensi_wajib),
    niceToHave: lines(k.kompetensi_tambahan),
    education: k.pendidikan_minimum ?? undefined,
    major: k.jurusan ?? undefined,
    minExperienceYears: k.pengalaman_minimum_tahun ?? undefined,
    languages: k.bahasa.map((b) => ({ language: b.bahasa, written: b.level_tertulis, spoken: b.level_lisan })),
    benefits: [],
    quota: a.jumlah_kebutuhan,
    postedAt: a.tanggal_posting,
    closingDate: a.tanggal_nonaktif,
    status: a.aktif ? "OPEN" : "CLOSED",
  };
}

/**
 * Semua lowongan yang sedang dibuka (fetch di-memo per request, jadi aman dipanggil beberapa kali). Daftar kosong
 * dijawab `data: []`; 404 berarti endpoint-nya tidak ada di api-portal-recruitment, jadi dilempar sebagai error, bukan "0 lowongan".
 */
async function openJobs(): Promise<Job[]> {
  const jobs = await hrisFetch<ApiJob[]>(ENDPOINTS.jobs.list, CACHE);
  if (!jobs) throw new Error(`GET ${ENDPOINTS.jobs.list.path} tidak ditemukan di ${HRIS_API_URL} (404).`);
  return jobs.map(toJob);
}

export async function listOpenJobs(filters: JobFilters = {}): Promise<Job[]> {
  const q = filters.q?.trim().toLowerCase();
  return (await openJobs())
    .filter((j) => !filters.department || j.department === filters.department)
    .filter((j) => !filters.location || j.region === filters.location)
    .filter((j) => !filters.type || j.employmentType === filters.type)
    .filter((j) => !q || [j.title, j.department, j.location, j.summary].some((s) => s.toLowerCase().includes(q)));
}

export async function getJobById(id: string): Promise<Job | null> {
  const job = await hrisFetch<ApiJob>(ENDPOINTS.jobs.detail(id), CACHE);
  return job ? toJob(job) : null;
}

/** Slug lama / salah ketik tetap menemukan lowongannya selama Job ID di akhir benar. */
export async function getJobBySlug(slug: string): Promise<Job | null> {
  const id = jobIdFromSlug(slug);
  return id ? getJobById(id) : null;
}

export async function getFacets() {
  const open = await openJobs();
  const count = (key: "department" | "region") => {
    const m = new Map<string, number>();
    for (const j of open) if (j[key]) m.set(j[key], (m.get(j[key]) ?? 0) + 1);
    return [...m.entries()].sort((a, b) => b[1] - a[1]);
  };
  return {
    departments: count("department"),
    regions: count("region"),
    total: open.length,
  };
}

/** Lowongan lain di departemen yang sama, untuk halaman job yang sudah ditutup. */
export async function relatedJobs(job: Job, limit = 3) {
  const open = (await openJobs()).filter((j) => j.id !== job.id);
  const same = open.filter((j) => j.department === job.department);
  return [...same, ...open.filter((j) => j.department !== job.department)].slice(0, limit);
}
