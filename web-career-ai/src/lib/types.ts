/**
 * Kontrak data Web Career. Bentuknya sengaja dibuat sama dengan yang akan
 * dikirim API Laravel nanti, sehingga mengganti adapter mock → api tidak
 * menyentuh komponen.
 *
 * Alur (lihat README): Web A = lowongan publik + lamaran tamu. Data portal kandidat (Web B) ada di portal-types.ts.
 */

export type EmploymentType = "FULL_TIME" | "CONTRACT" | "INTERNSHIP" | "TRAINEE";

export type JobLanguage = { language: string; written: string | null; spoken: string | null };

export type Job = {
  id: string;
  slug: string;
  /** Nomor PTK di HRIS — sumber lowongan ini. */
  ptkNo: string;
  title: string;
  /** Group company (mis. FR / ANJT) — header surat mengikuti perusahaan penempatan. */
  groupCompany: string;
  businessUnit: string;
  department: string;
  /** Nama lokasi + kota, mis. "Corporate Office, Jakarta". */
  location: string;
  /** Nilai filter "Lokasi" (dari API: sama dengan `location`). */
  region: string;
  /** Kota & provinsi lokasi, untuk alamat di JSON-LD JobPosting. */
  city?: string;
  province?: string;
  /** Kosong bila PTK belum punya status karyawan. */
  employmentType?: EmploymentType;
  /** Lama kontrak / magang dalam bulan; kosong = tanpa batas. */
  durationMonths?: number;
  /** Golongan; belum dikirim API. */
  level?: string;
  summary: string;
  responsibilities: string[];
  /** Kompetensi wajib. Pendidikan, pengalaman, dan bahasa ada di field masing-masing. */
  qualifications: string[];
  niceToHave?: string[];
  education?: string;
  major?: string;
  minExperienceYears?: number;
  languages?: JobLanguage[];
  benefits: string[];
  quota: number;
  postedAt: string; // ISO date — active date
  closingDate: string; // ISO date — inactive date
  status: "OPEN" | "CLOSED";
  /** Atasan; belum dikirim API. */
  hiringManager?: string;
  /** Posisi ini memakai assignment / technical test (mapping per posisi di HRIS). */
  assignmentTest?: boolean;
};

/** Sama dengan enum EducationLevel di api-portal-recruitment (POST /apply `pendidikan_terakhir`). */
export const EDUCATION_LEVELS = ["SMA/SMK", "D3", "D4", "S1", "S2", "S3"] as const;
export type EducationLevel = (typeof EDUCATION_LEVELS)[number];

/** Candidate Profile Form — diisi tamu saat melamar di Web A (diagram Database Candidate). */
export type CandidateProfile = {
  email: string;
  phone: string;
  firstName: string;
  lastName: string;
  birthDate: string;
  /** Kode provinsi (mst_provinsi.kode), dari GET /provinsi. */
  domicile: string;
  /** Source Info: kode dari GET /source-info, dikirim sebagai kode_sumber_kandidat. */
  sourceInfo: string;
  freshGraduate: boolean;
  lastEducation: EducationLevel;
  /** Years of experience; 0 untuk fresh graduate. */
  yearsOfExperience: number;
  /** Posisi terakhir: kode dari GET /posisi (kosong bila diketik di "Lainnya" atau fresh graduate). */
  positionCode: string;
  /** Posisi terakhir yang diketik di "Lainnya"; hanya dikirim bila [positionCode] kosong. */
  positionExperience: string;
  /** Perusahaan terakhir (kosong untuk fresh graduate). */
  lastCompany: string;
  cvFileName: string;
};
