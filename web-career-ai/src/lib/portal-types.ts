/**
 * Bentuk data portal kandidat (Web B) seperti dikirim api-portal-recruitment `/portal/...` dan api-recruitment-login.
 * Nama field mengikuti API (bahasa Indonesia); dokumentasi: api-portal-recruitment docs/api-endpoints.md bagian 5.
 */

/** Tahap proses rekrutmen. Dokumen administrasi bukan tahap lagi, tetapi form (`administration_form`). */
export const RECRUITMENT_STEPS = ["screening", "interview", "technical_test", "psychotest", "offering", "mcu", "onboarding"] as const;
export type RecruitmentStep = (typeof RECRUITMENT_STEPS)[number];
export type StepProgress = "not_started" | "in_progress" | "passed" | "failed";
export type RecruitmentStatus = "in_process" | "failed" | "withdrawn" | "completed";

/** Form yang bisa ditempel template rekrutmen pada sebuah tahap; HR memeriksa tiap form (konfirmasi, atau tolak dengan catatan). */
export const CANDIDATE_FORMS = ["profile_form", "application_form", "cnb_form", "administration_form"] as const;
export type CandidateForm = (typeof CANDIDATE_FORMS)[number];
export type FormStatus = "not_started" | "submitted" | "confirmed" | "rejected";

/** Form dari lamaran Web A yang dikirim ulang lewat POST /portal/forms/{jenis_form}/submit setelah ditolak HR. */
export const RESUBMIT_FORMS = ["profile_form"] as const;
export type ResubmitForm = (typeof RESUBMIT_FORMS)[number];

export type ProcessForm = {
  jenis_form: CandidateForm;
  status: FormStatus;
  submitted_at: string | null;
  /** Alasan HR, hanya bila `rejected`. Form administrasi selalu null: alasannya per dokumen (`alasan_ditolak`). */
  catatan: string | null;
  /** `not_started` atau `rejected`, dan tahapnya belum lolos. */
  editable: boolean;
};
export type ProcessStep = { tahapan: RecruitmentStep; progress: StepProgress; forms: ProcessForm[] };
/** Tahap dengan `urutan` sama berjalan bersamaan; tahap berikutnya baru `open` setelah semua tahap sebelumnya lolos. */
export type ProcessStage = { urutan: number; open: boolean; passed: boolean; steps: ProcessStep[] };
/** GET /portal/process. Form tahap yang belum `open` tidak dikirim (`forms: []`). */
export type PortalProcess = { status_rekrutmen: RecruitmentStatus; stages: ProcessStage[] };

/** Satu form beserta tahapnya, atau null bila form itu tidak ada di tahap yang sudah terbuka (atau tidak ada di proses). */
export function findForm(process: PortalProcess, jenis: CandidateForm): (ProcessForm & { tahapan: RecruitmentStep }) | null {
  for (const stage of process.stages) {
    for (const step of stage.steps) {
      const form = step.forms.find((f) => f.jenis_form === jenis);
      if (form) return { ...form, tahapan: step.tahapan };
    }
  }
  return null;
}

export function findStep(process: PortalProcess, tahapan: RecruitmentStep): ProcessStep | null {
  for (const stage of process.stages) {
    const step = stage.steps.find((s) => s.tahapan === tahapan);
    if (step) return step;
  }
  return null;
}

export type Ref = { kode: string; nama: string };

export type PortalInterview = {
  id: number;
  waktu_mulai: string | null;
  waktu_selesai: string | null;
  mode: "offline" | "online" | null;
  lokasi: string | null;
  link: string | null;
  status: "scheduled" | "done" | "rescheduled" | "cancelled" | "no_show";
};

export type PortalStatus = {
  kode: string;
  nama_depan: string;
  nama_belakang: string | null;
  email: string;
  status_rekrutmen: RecruitmentStatus;
  tahap: string | null;
  applied_at: string | null;
  portal_submitted_at: string | null;
  account_expired_at: string | null;
  lowongan: {
    job_id: string | null;
    kode_talent_request: string;
    posisi: Ref | null;
    department: Ref | null;
    lokasi: (Ref & { kota: string | null }) | null;
    perusahaan: Ref | null;
    tipe_karyawan: Ref | null;
  } | null;
  interviews: PortalInterview[];
  onboarding: { tanggal_bergabung: string | null } | null;
};

export type CandidateDetail = {
  jenis_kelamin: string | null;
  kewarganegaraan: string | null;
  tempat_lahir: string | null;
  /** Teks "Lainnya" bila kota tidak ada di master (tempat_lahir kosong); begitu juga institusi & jurusan. */
  tempat_lahir_lainnya?: string | null;
  tanggal_lahir: string | null;
  kode_status_pernikahan: string | null;
  kode_agama: string | null;
  /** Jalan, RT/RW, dsb. Bagian alamat lain: kecamatan, kota & provinsi (kode master bila Indonesia, teks `_lainnya` bila di luar), kode pos, negara. */
  alamat_saat_ini: string | null;
  kode_kecamatan_saat_ini?: string | null;
  kecamatan_saat_ini_lainnya?: string | null;
  kode_kota_saat_ini?: string | null;
  kota_saat_ini_lainnya?: string | null;
  kode_provinsi_saat_ini?: string | null;
  provinsi_saat_ini_lainnya?: string | null;
  kode_pos_saat_ini?: string | null;
  kode_negara_saat_ini?: string | null;
  /** Hanya dibaca: alamat lengkap dalam satu baris (gabungan bagian-bagiannya, nama kota/provinsi/negara). */
  alamat_saat_ini_lengkap?: string | null;
  alamat_ktp_sama: boolean | null;
  alamat_ktp: string | null;
  kode_kecamatan_ktp?: string | null;
  kecamatan_ktp_lainnya?: string | null;
  kode_kota_ktp?: string | null;
  kota_ktp_lainnya?: string | null;
  kode_provinsi_ktp?: string | null;
  provinsi_ktp_lainnya?: string | null;
  kode_pos_ktp?: string | null;
  kode_negara_ktp?: string | null;
  alamat_ktp_lengkap?: string | null;
  no_identitas: string | null;
  media_sosial: string | null;
  tinggi_badan: string | number | null;
  berat_badan: string | number | null;
  jenjang: string | null;
  kode_institusi_pendidikan: string | null;
  institusi_pendidikan_lainnya?: string | null;
  kode_jurusan_pendidikan: string | null;
  jurusan_pendidikan_lainnya?: string | null;
  fakultas: string | null;
  pendidikan_tertinggi: boolean | null;
  tahun_mulai: number | null;
  tahun_selesai: number | null;
  ipk: string | number | null;
  pernah_melamar: boolean | null;
  keterangan_pernah_melamar: string | null;
  punya_usaha_sampingan: boolean | null;
  /** Jawaban satu baris versi lama (tidak ditanyakan lagi). */
  keterangan_usaha_sampingan: string | null;
  jenis_usaha: string | null;
  lokasi_usaha: string | null;
  /** Luas lahan / skala usaha, teks bebas dengan satuannya. */
  skala_usaha: string | null;
  peran_usaha: "pemilik" | "pengelola" | "mitra" | "lainnya" | null;
  peran_usaha_lainnya: string | null;
  punya_kerabat_di_perusahaan: boolean | null;
  nama_kerabat: string | null;
  kode_hubungan_kerabat: string | null;
  darurat_nama: string | null;
  darurat_kode_hubungan: string | null;
  darurat_no_hp: string | null;
  darurat_alamat: string | null;
};

export type FamilyRow = {
  id: number;
  nama: string;
  kode_hubungan: string;
  /** L / P; diisi API untuk ayah, ibu, suami, istri. */
  jenis_kelamin: string | null;
  /** Diisi API (kode "Nikah" master HRIS, mis. MS004) untuk suami / istri. */
  kode_status_pernikahan: string | null;
  tanggal_lahir: string | null;
  masih_hidup: boolean;
  pekerjaan: string | null;
};
export type TrainingRow = { id: number; subjek: string; penyelenggara: string | null; durasi: string | null; periode: string | null };
export type JobExperienceRow = {
  id: number;
  nama_perusahaan: string;
  /** `YYYY-MM`; kosong pada baris lama (yang masih punya `periode`). */
  tanggal_mulai: string | null;
  /** `YYYY-MM`; null = masih bekerja di sini. */
  tanggal_selesai: string | null;
  periode: string | null;
  lokasi_kerja: string | null;
  posisi_terakhir: string | null;
  posisi_dalam_struktur: string | null;
  tanggung_jawab: string | null;
  alasan_keluar: string | null;
};
export type ReferenceRow = { id: number; nama: string; kode_hubungan: string | null; no_hp: string | null; perusahaan: string | null };

export type PortalProfile = {
  kode: string;
  kode_talent_request: string;
  nama_depan: string;
  nama_belakang: string | null;
  no_hp: string;
  email: string;
  kode_domisili: string | null;
  is_fresh_graduate: boolean | null;
  tahun_pengalaman: string | number | null;
  kode_posisi: string | null;
  portal_submitted_at: string | null;
  detail: CandidateDetail | null;
  families: FamilyRow[];
  trainings: TrainingRow[];
  job_experiences: JobExperienceRow[];
  references: ReferenceRow[];
  account_expired_at: string | null;
};

/** Daftar yang bisa diisi kandidat di form lamaran: path API dan kunci di GET /portal. */
export const PROFILE_LISTS = {
  families: { path: "families", key: "families" },
  trainings: { path: "trainings", key: "trainings" },
  experiences: { path: "job-experiences", key: "job_experiences" },
  references: { path: "references", key: "references" },
} as const;
export type ProfileList = keyof typeof PROFILE_LISTS;

export type CnbComponentDef = {
  kode: string;
  /** "A" | "C" | "D" pada daftar lama; kode section template (mis. RFS012) bila dari template C&B Form. */
  seksi: string;
  /** Judul section & label baris dari template; tanpa ini dipakai teks i18n per kode. */
  seksi_judul?: string;
  label?: string;
  tipe: "amount" | "ya_tidak" | "hari" | "teks";
  kolom: string[];
  /** Jumlah baris per sisi (7 untuk komponen "lainnya": Tunjangan Lainnya, Tunjangan Tahunan Lainnya, Benefit Lainnya; selain itu 1). */
  maks_baris?: number;
  /** Nett/gross bawaan form Excel per baris dan sisi; null = tanpa basis. Hanya saran. */
  basis_default?: { current: "nett" | "gross"; expected: "nett" | "gross" }[] | null;
};

export type PortalMasters = {
  jenis_kelamin: Ref[];
  jenjang: Ref[];
  agama: Ref[];
  status_pernikahan: Ref[];
  negara: Ref[];
  /** Provinsi Indonesia, untuk alamat (kota/kabupaten-nya: GET /portal/masters/kota?provinsi=). */
  provinsi: Ref[];
  hubungan: Ref[];
  /** Hubungan kontak darurat yang diterima HRIS (Ayah, Ibu, Suami, Istri, Anak). */
  hubungan_darurat: Ref[];
  /** `hubungan` tanpa Teman, Atasan, Rekan kerja: pilihan hubungan di daftar keluarga. */
  hubungan_keluarga: Ref[];
  jurusan: Ref[];
  tipe_ptkp: Ref[];
  bank: Ref[];
  cnb_komponen: CnbComponentDef[];
};

export type TechnicalTest = {
  id: number;
  deskripsi: string | null;
  deadline: string | null;
  status: "assigned" | "submitted" | "passed" | "failed" | "cancelled";
  submitted_at: string | null;
  has_brief: boolean;
  has_jawaban: boolean;
};

export type AdminDocument = {
  id: number;
  kode_dokumen: string;
  /** false = opsional: boleh tidak diunggah */
  wajib: boolean;
  nama: string;
  deskripsi: string | null;
  status: "requested" | "uploaded" | "approved" | "rejected";
  nama_file: string | null;
  /** data dokumen yang sudah disimpan (KTP, KK, NPWP, ...), lihat DOC_FIELDS */
  data: Record<string, string | number | null> | null;
  uploaded_at: string | null;
  alasan_ditolak: string | null;
  has_file: boolean;
};
export type DocumentRequest = { id: number; deadline: string | null; status: "open" | "passed" | "failed" | "cancelled"; documents: AdminDocument[] };

export type PortalMcu = {
  id: number;
  tanggal: string | null;
  lab: { kode: string; nama: string; alamat: string | null; telp: string | null } | null;
  alamat: string | null;
  status: "scheduled" | "cancelled" | "done";
  has_letter: boolean;
};

/** Satu baris C&B Form dari template kandidat (GET /portal/cnb `definisi`). */
export type CnbLineDef = {
  kode_field: string;
  label: string;
  seksi: string;
  seksi_judul: string;
  cnb_isian: "amount" | "ya_tidak" | "hari" | "teks" | "ya_tidak_teks" | "ya_tidak_amount_tenor";
  kolom: string[];
  berulang: boolean;
  maks_baris: number;
  basis_default: { current: "nett" | "gross"; expected: "nett" | "gross" }[] | null;
  wajib: boolean;
  kode_komponen_gaji: string | null;
};

export type CnbItem = {
  /** Kode baris template (nama lama; isinya = kode_field). */
  kode_komponen: string;
  kode_field?: string;
  /** Nama baris: label template, atau nama yang diisi kandidat untuk baris "lainnya". */
  nama_komponen?: string;
  sisi: "current" | "expected";
  basis?: "nett" | "gross" | null;
  jumlah?: string | number | null;
  ya_tidak?: boolean | null;
  hari?: number | null;
  keterangan?: string | null;
  /** Nama baris Benefit Lainnya (keterangan-nya isi teks tiap sisi). */
  nama?: string | null;
  urutan?: number;
  tenor_tahun?: number | null;
};

/** GET /portal/cnb: form C&B milik kandidat (bukan lagi bagian offering). */
export type PortalCnb = {
  id: number;
  nama: string;
  tanggal_lahir: string | null;
  status: "not_started" | "submitted" | "confirmed" | "rejected" | null;
  catatan: string | null;
  kode_tipe_ptkp: string | null;
  posisi_saat_ini: string | null;
  perusahaan_saat_ini: string | null;
  thp_saat_ini: string | number | null;
  thp_diharapkan: string | number | null;
  submitted_at: string | null;
  items: CnbItem[];
  /** Baris form dari template C&B Form kandidat; kosong/absen pada API lama (pakai daftar tetap). */
  definisi?: CnbLineDef[];
  /** urutan: 1 = slip gaji bulan terakhir, 2 = 1 bulan sebelumnya (keduanya wajib kecuali fresh graduate); null = unggahan lama. */
  payslips: { id: number; urutan: 1 | 2 | null; file_nama_file: string | null; file_uploaded_at: string | null }[];
};

export type PortalOffering = {
  id: number;
  status: "open" | "passed" | "failed" | "cancelled";
  nama: string;
  tanggal_lahir: string | null;
  letter: {
    id: number;
    letter_uploaded_at: string | null;
    signed_status: "uploaded" | "rejected" | "approved" | null;
    signed_uploaded_at: string | null;
    /** nama file salinan bertanda tangan yang diunggah kandidat (GET /portal/offering/signed) */
    signed_nama_file?: string | null;
    alasan_ditolak: string | null;
  } | null;
};

export type PortalNotification = { id: number; at: string; aksi: string; tahapan: string | null; ke: string | null };

/* Dipakai halaman server (offering/cnb/page.tsx); bukan di cnb-form.tsx karena file "use client" tidak boleh dipanggil dari server. */
/**
 * Baris form dari template C&B Form (`definisi`) dalam bentuk yang dipakai form ini. Baris "lainnya" (berulang) memakai kolom nama
 * yang dikenal form: `keterangan` pada baris nominal, `nama` pada baris lain; API menyimpannya sebagai nama_komponen.
 */
export function cnbDefsFromTemplate(lines: CnbLineDef[]): CnbComponentDef[] {
  return lines.map((d) => ({
    kode: d.kode_field,
    seksi: d.seksi,
    seksi_judul: d.seksi_judul,
    label: d.label,
    tipe: d.cnb_isian === "amount" ? "amount" : d.cnb_isian === "hari" ? "hari" : d.cnb_isian === "teks" ? "teks" : "ya_tidak",
    kolom: d.berulang ? [...d.kolom, d.cnb_isian === "amount" ? "keterangan" : "nama"] : d.kolom,
    maks_baris: d.maks_baris,
    basis_default: d.basis_default,
  }));
}
