"use server";

import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { revalidatePath } from "next/cache";
import { clearSession, getSession, NOTIF_SEEN_COOKIE, setSession } from "../session";
import { changePassword, forgotPassword, login, logout, portalCall, resetPassword, searchMaster } from "../services/portal";
import { MustChangePasswordError, SessionExpiredError, type ApiResult } from "../api/portal-client";
import { PROFILE_LISTS, RESUBMIT_FORMS, type PortalProcess, type PortalProfile, type ProfileList, type Ref, type ResubmitForm } from "../portal-types";
import { fileAllowed, type UploadKind } from "../uploads";
import { safePath } from "../format";
import { PHONE_RE } from "../schemas";
import { COOKIE_SECURE } from "@/config/environment";
import { getI18n } from "@/i18n/server";
import { missingFieldLabel } from "@/app/portal/(app)/form/form-config";
import { apiErrorText } from "../api-error-text";
import type { Locale } from "@/i18n/config";

/** Hasil server action portal: pesan umum, error per isian (pesan dari API), atau berhasil. */
export type ActionState = { error?: string; email?: string; fieldErrors?: Record<string, string>; ok?: boolean; missing?: string[]; row?: Record<string, unknown> } | undefined;

const refresh = () => revalidatePath("/portal", "layout");

// ---------------------------------------------------------------------------------------------------------------
// Akun & login

/** Aturan password sama dengan API: min. 8 karakter, huruf dan angka, dan kedua isian sama. */
async function passwordProblem(password: string, confirm: string): Promise<string | undefined> {
  const { t } = await getI18n();
  const p = t.portal.auth.password;
  if (password.length < 8) return p.min;
  if (!/[A-Za-z]/.test(password)) return p.letter;
  if (!/\d/.test(password)) return p.number;
  if (password !== confirm) return p.match;
}

export async function loginAction(_: ActionState, form: FormData): Promise<ActionState> {
  const { t } = await getI18n();
  const l = t.portal.auth.login;
  const email = String(form.get("email") ?? "").trim();
  const password = String(form.get("password") ?? "");
  if (!email || !password) return { error: l.required };

  const res = await login(email, password);
  // email dikirim balik: React mengosongkan form sesudah aksi, kandidat cukup mengulang password
  if (!res.ok) return { error: l[res.error], email };
  await setSession(res.session);
  if (res.session.mustChangePassword) redirect("/portal/change-password");
  redirect(safePath(form.get("next"), "/portal"));
}

/** Login pertama: password dari email wajib diganti sebelum portal bisa dibuka. */
export async function firstPasswordAction(_: ActionState, form: FormData): Promise<ActionState> {
  const { t } = await getI18n();
  const cp = t.portal.auth.changePassword;
  const session = await getSession();
  if (!session) redirect("/portal/login");

  const current = String(form.get("current") ?? "");
  const password = String(form.get("password") ?? "");
  const problem = await passwordProblem(password, String(form.get("confirmPassword") ?? ""));
  if (problem) return { error: problem };
  if (password === current) return { error: t.portal.auth.password.different };

  const res = await callLogin(() => changePassword(session.token, current, password));
  if (!res.ok) return { error: res.status === 400 && !res.errors ? cp.wrongCurrent : firstError(res) ?? t.portal.errors.generic };
  await setSession({ ...session, mustChangePassword: false });
  redirect("/portal?welcome=1");
}

/** Ganti password dari halaman Akun. */
export async function changePasswordAction(_: ActionState, form: FormData): Promise<ActionState> {
  const { t } = await getI18n();
  const ac = t.portal.account;
  const session = await getSession();
  if (!session) redirect("/portal/login");

  const password = String(form.get("password") ?? "");
  const problem = await passwordProblem(password, String(form.get("confirmPassword") ?? ""));
  if (problem) return { error: problem };

  const res = await callLogin(() => changePassword(session.token, String(form.get("current") ?? ""), password));
  if (!res.ok) return { error: res.status === 400 && !res.errors ? ac.wrongCurrent : firstError(res) ?? t.portal.errors.generic };
  return { ok: true };
}

export async function forgotPasswordAction(form: FormData) {
  const email = String(form.get("email") ?? "").trim();
  if (email) await forgotPassword(email);
  redirect("/portal/forgot-password?sent=1");
}

export async function resetPasswordAction(_: ActionState, form: FormData): Promise<ActionState> {
  const { t } = await getI18n();
  const password = String(form.get("password") ?? "");
  const problem = await passwordProblem(password, String(form.get("confirmPassword") ?? ""));
  if (problem) return { error: problem };

  const res = await resetPassword(String(form.get("token") ?? ""), password);
  if (res.status === 400 && !res.errors) return { error: t.portal.auth.reset.invalid, missing: ["token"] };
  if (!res.ok) return { error: firstError(res) ?? t.portal.errors.generic };
  redirect("/portal/login?reset=1");
}

export async function logoutAction() {
  const session = await getSession();
  if (session) await logout(session.token);
  await clearSession();
  redirect("/portal/login");
}

/** Panggilan ke layanan login yang memakai token: token habis → login ulang. */
async function callLogin<T>(fn: () => Promise<ApiResult<T>>): Promise<ApiResult<T>> {
  try {
    return await fn();
  } catch (e) {
    if (e instanceof SessionExpiredError || e instanceof MustChangePasswordError) {
      await clearSession();
      redirect("/portal/login?expired=1");
    }
    throw e;
  }
}

// ---------------------------------------------------------------------------------------------------------------
// Form lamaran

function firstError(res: ApiResult<unknown>) {
  const first = res.errors && Object.values(res.errors)[0];
  return first?.[0] ?? res.message;
}

/** Error per isian dari API (bahasa Inggris) dalam bahasa portal: lihat [apiErrorText]. */
function fieldErrors(res: ApiResult<unknown>, locale: Locale) {
  return res.errors ? Object.fromEntries(Object.entries(res.errors).map(([k, v]) => [k, apiErrorText(v[0], locale)])) : undefined;
}

/** Hasil umum mutasi portal: 400 → error per isian, 409 → terkunci / ditolak, lainnya → pesan umum. */
async function result(res: ApiResult<unknown>, lockedMessage?: string): Promise<ActionState> {
  const { t, locale } = await getI18n();
  if (res.ok) {
    refresh();
    return { ok: true };
  }
  if (res.status === 400) return { error: t.portal.form.errorsCount(Object.keys(res.errors ?? {}).length || 1), fieldErrors: fieldErrors(res, locale) };
  if (res.status === 409) return { error: lockedMessage ?? t.portal.errors.locked };
  const message = res.message ? apiErrorText(res.message, locale) : undefined;
  if (res.status === 422) return { error: message ?? t.portal.errors.generic, missing: ((res.body as { data?: { missing?: string[] } })?.data?.missing) ?? [] };
  return { error: message ?? t.portal.errors.generic };
}

/** Data diri, pendidikan, pertanyaan lain, kontak darurat (PUT /portal/detail; semua isian opsional). */
export async function saveDetailAction(data: Record<string, unknown>): Promise<ActionState> {
  const { t } = await getI18n();
  const res = await portalCall("/portal/detail", { method: "PUT", json: data });
  // 409 di sini: KTP + tanggal lahir cocok dengan orang yang di-blacklist, atau form sudah terkunci
  return result(res, res.message?.includes("submitted") ? t.portal.form.locked : t.portal.form.blocked);
}

/** Tambah / ubah satu baris daftar; `row` = baris tersimpan dari API, supaya daftar langsung diperbarui tanpa menunggu refresh. */
export async function saveListRowAction(list: ProfileList, id: number | null, data: Record<string, unknown>): Promise<ActionState> {
  const path = `/portal/${PROFILE_LISTS[list].path}${id ? `/${id}` : ""}`;
  const res = await portalCall<Record<string, unknown>>(path, { method: id ? "PUT" : "POST", json: data });
  const state = await result(res);
  return state?.ok && res.data && typeof res.data === "object" ? { ...state, row: res.data } : state;
}

export async function deleteListRowAction(list: ProfileList, id: number): Promise<ActionState> {
  return result(await portalCall(`/portal/${PROFILE_LISTS[list].path}/${id}`, { method: "DELETE" }));
}

/** Pencarian kota / institusi untuk kotak pencarian di form (min. 2 huruf). */
export async function searchMasterAction(list: "kota" | "institusi", search: string): Promise<Ref[]> {
  if (search.trim().length < 2) return [];
  return searchMaster(list, { search: search.trim() });
}

/** Semua kota/kabupaten satu provinsi, atau semua kecamatan satu kota: pilihan berjenjang alamat (FormField.dependsOn). */
export async function dependentMasterAction(
  { list, param }: { list: "kota"; param: "provinsi" } | { list: "kecamatan"; param: "kota" },
  value: string,
): Promise<Ref[]> {
  if (!value.trim()) return [];
  return searchMaster(list, { [param]: value.trim() });
}

/**
 * 422 = data diri belum ada. 409 punya beberapa sebab (sudah dikirim, form belum terbuka / tidak ada di proses, proses selesai);
 * pesan API hanya bahasa Inggris, jadi sebabnya dibaca dari keadaan terbaru.
 */
export async function submitFormAction(): Promise<ActionState> {
  const { t } = await getI18n();
  const fm = t.portal.form;
  const res = await portalCall("/portal/submit", { method: "POST" });
  // 422: data diri belum ada, atau (data.missing) isian yang dibutuhkan HRIS masih kosong
  if (res.status === 422) {
    const body = res.body as { data?: { missing?: unknown; reason?: unknown } } | null;
    if (body?.data?.reason === "unmarried_with_spouse") return { error: fm.unmarriedWithSpouse };
    const missing = Array.isArray(body?.data?.missing) ? (body.data.missing as string[]) : [];
    if (!missing.length) return { error: fm.missingDetail };
    const labels = [...new Set(missing.map((k) => missingFieldLabel(fm, k)))];
    return { error: fm.missingRequired(labels.join(", ")) };
  }
  if (res.status !== 409) return result(res);

  refresh();
  const [profile, process] = await Promise.all([portalCall<PortalProfile>("/portal"), portalCall<PortalProcess>("/portal/process")]);
  if (profile.ok && profile.data.portal_submitted_at) return { error: fm.locked };
  if (process.ok && process.data.status_rekrutmen !== "in_process") return { error: fm.processOver };
  return { error: fm.notOpenTitle };
}

/**
 * Kirim data kandidat (pertama kali atau setelah dikembalikan HR) atau kirim ulang form profil kandidat setelah HR
 * mengembalikannya (POST /portal/forms/{jenis_form}/submit). API hanya menerima isian ini; data diri, pendidikan & pengalaman
 * data kandidat disimpan lebih dulu per bagian (422 `missing` bila yang wajib belum diisi).
 */
export async function resubmitFormAction(jenis: ResubmitForm, _: ActionState, form: FormData): Promise<ActionState> {
  const { t } = await getI18n();
  const r = t.portal.resubmit;
  if (!RESUBMIT_FORMS.includes(jenis)) return { error: r.notInProcess };

  const text = (key: string) => String(form.get(key) ?? "").trim();
  const fresh = form.get("is_fresh_graduate") === "1";
  const years = fresh ? "0" : text("tahun_pengalaman");
  const data = {
    nama_depan: text("nama_depan"),
    nama_belakang: text("nama_belakang") || null,
    no_hp: text("no_hp"),
    kode_domisili: text("kode_domisili"),
    is_fresh_graduate: fresh,
    ...(years !== "" && { tahun_pengalaman: years }),
  };

  const missing: Record<string, string> = {};
  if (data.nama_depan.length < 2) missing.nama_depan = t.validation.firstName;
  if (!PHONE_RE.test(data.no_hp)) missing.no_hp = t.validation.phone;
  if (!data.kode_domisili) missing.kode_domisili = t.validation.domicile;
  if (years !== "" && !/^\d{1,3}(\.\d)?$/.test(years)) missing.tahun_pengalaman = t.validation.numbersOnly;
  if (Object.keys(missing).length) return { error: t.portal.form.errorsCount(Object.keys(missing).length), fieldErrors: missing };

  const res = await portalCall(`/portal/forms/${jenis}/submit`, { method: "POST", json: data });
  if (res.status === 404) return { error: r.notInProcess };
  if (res.status === 409) {
    refresh();
    const process = await portalCall<PortalProcess>("/portal/process");
    return { error: process.ok && process.data.status_rekrutmen !== "in_process" ? r.errors.processOver : r.errors.notOpen };
  }
  return result(res);
}

// ---------------------------------------------------------------------------------------------------------------
// Tahapan

export async function withdrawAction(_: ActionState, form: FormData): Promise<ActionState> {
  const { t } = await getI18n();
  const alasan = String(form.get("alasan") ?? "").trim();
  if (alasan.length < 3) return { error: t.portal.overview.reasonRequired };
  return result(await portalCall("/portal/withdraw", { method: "POST", json: { alasan } }));
}

/** Satu file dari form → multipart ke API, dengan cek jenis & ukuran yang sama dengan API. */
async function upload(
  path: string,
  form: FormData,
  field: string,
  kind: UploadKind,
  apiField = "file",
  extra: Record<string, string> = {},
): Promise<ActionState> {
  const { t } = await getI18n();
  const file = form.get(field);
  if (!(file instanceof File) || !fileAllowed(file, kind)) return { error: t.upload.invalid[kind] };
  const body = new FormData();
  body.set(apiField, file, file.name);
  for (const [key, value] of Object.entries(extra)) body.set(key, value);
  // data dokumen administrasi (JSON) ikut dikirim bersama file-nya
  const data = form.get("data");
  if (typeof data === "string") body.set("data", data);
  return result(await portalCall(path, { method: "POST", form: body }));
}

export async function uploadTestAnswerAction(id: number, form: FormData) {
  return upload(`/portal/technical-tests/${id}/answer`, form, "file", "zip", "jawaban");
}

/** Unggah dokumen; `form` boleh membawa `data` (JSON) untuk dokumen yang punya isian. Error isian kembali per field (`data.<field>`). */
export async function uploadDocumentAction(requestId: number, itemId: number, form: FormData) {
  return upload(`/portal/document-administrations/${requestId}/documents/${itemId}/upload`, form, "file", "document");
}

/** Perbaiki data dokumen yang sudah diunggah tanpa ganti file (PUT .../data). */
export async function saveDocumentDataAction(requestId: number, itemId: number, data: Record<string, string>): Promise<ActionState> {
  return result(await portalCall(`/portal/document-administrations/${requestId}/documents/${itemId}/data`, { method: "PUT", json: { data } }));
}

/**
 * Hasil tulis form C&B. Tulisan yang ditolak 409 membawa `data.reason` (process_over, not_open, submitted, not_returned); tiap
 * alasan punya pesan sendiri. 409 tanpa alasan memakai pesan umum.
 */
async function cnbResult(res: ApiResult<unknown>): Promise<ActionState> {
  if (res.status === 409) {
    const { t } = await getI18n();
    const reason = (res.body as { data?: { reason?: string } })?.data?.reason;
    const message: Record<string, string> = {
      process_over: t.portal.resubmit.errors.processOver,
      not_open: t.portal.resubmit.errors.notOpen,
      submitted: t.portal.offering.cnbChecking,
      not_returned: t.portal.offering.cnbConfirmed,
    };
    if (reason && message[reason]) return result(res, message[reason]);
  }
  return result(res);
}

export async function saveCnbAction(data: Record<string, unknown>): Promise<ActionState> {
  return cnbResult(await portalCall("/portal/cnb", { method: "PUT", json: data }));
}

/** 422 {missing: [...]}: yang masih kurang ditampilkan per item. */
export async function submitCnbAction(): Promise<ActionState> {
  return cnbResult(await portalCall("/portal/cnb/submit", { method: "POST" }));
}

/** Slip gaji ke slotnya (1 = bulan terakhir, 2 = 1 bulan sebelumnya); file baru menggantikan file lama di slot itu. */
export async function uploadPayslipAction(urutan: 1 | 2, form: FormData) {
  return upload("/portal/cnb/payslips", form, "file", "document", "file", { urutan: String(urutan) });
}

export async function deletePayslipAction(id: number): Promise<ActionState> {
  return cnbResult(await portalCall(`/portal/cnb/payslips/${id}`, { method: "DELETE" }));
}

export async function uploadSignedAction(form: FormData) {
  return upload("/portal/offering/signed", form, "file", "document");
}

export async function markNotificationsReadAction() {
  const now = new Date();
  // waktu API = WIB: simpan "Y-m-d H:i:s" WIB supaya bisa dibandingkan langsung dengan `at` notifikasi
  const wib = new Date(now.getTime() + 7 * 3600_000).toISOString().slice(0, 19).replace("T", " ");
  (await cookies()).set(NOTIF_SEEN_COOKIE, wib, { path: "/", httpOnly: true, sameSite: "lax", maxAge: 60 * 60 * 24 * 365, secure: COOKIE_SECURE });
  refresh();
}
