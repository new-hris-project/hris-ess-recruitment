import type { Metadata } from "next";
import { getMasters, getProcess, getProfile, searchMaster } from "@/lib/services/portal";
import { findForm } from "@/lib/portal-types";
import { BackLink, EmptyState, PageHeader, Panel } from "@/components/ui";
import { wib } from "@/lib/format";
import { getI18n } from "@/i18n/server";
import { ProfileForm } from "./profile-form";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getI18n();
  return { title: t.portal.form.metaTitle };
}

/**
 * Form lamaran (GET /portal): data diri + empat daftar. Hanya terbuka bila form lamaran ada di tahap proses yang sudah terbuka
 * (GET /portal/process). Setelah dikirim (portal_submitted_at) form hanya bisa dibaca, sampai HR mengembalikannya dengan catatan.
 */
export default async function ApplicationFormPage() {
  const [{ t, f }, profile, process] = await Promise.all([getI18n(), getProfile(), getProcess()]);
  const fm = t.portal.form;
  const form = findForm(process, "application_form");

  if (!form) {
    return (
      <div className="space-y-6">
        <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
        <PageHeader eyebrow={fm.eyebrow} title={fm.title} />
        <Panel>
          <EmptyState title={fm.notOpenTitle} body={fm.notOpenBody} />
        </Panel>
      </div>
    );
  }

  const detail = profile.detail;
  // nama untuk kode kota, kecamatan & institusi yang sudah tersimpan (daftar panjang: dicari, tidak dikirim lengkap): tempat
  // lahir, dan kota/kabupaten & kecamatan alamat saat ini & KTP
  const codes = (...k: (string | null | undefined)[]) => [...new Set(k.filter((x): x is string => !!x))];
  const saved: ["kota" | "kecamatan" | "institusi", string][] = [
    ...codes(detail?.tempat_lahir, detail?.kode_kota_saat_ini, detail?.kode_kota_ktp).map((k) => ["kota", k] as ["kota", string]),
    ...codes(detail?.kode_kecamatan_saat_ini, detail?.kode_kecamatan_ktp).map((k) => ["kecamatan", k] as ["kecamatan", string]),
    ...codes(detail?.kode_institusi_pendidikan).map((k) => ["institusi", k] as ["institusi", string]),
  ];
  const [masters, ...found] = await Promise.all([getMasters(), ...saved.map(([list, kode]) => searchMaster(list, { kode }))]);
  const searchLabels = Object.fromEntries(found.flat().map((r) => [r.kode, r.nama]));

  const over = process.status_rekrutmen !== "in_process";
  const sentAt = profile.portal_submitted_at && f.dateTime(wib(profile.portal_submitted_at));
  const description = sentAt ? (form.status === "confirmed" ? fm.confirmedIntro(sentAt) : fm.submittedIntro(sentAt)) : over ? fm.processOver : fm.intro;

  return (
    <div className="space-y-6">
      <BackLink href="/portal">{t.portal.nav.overview}</BackLink>
      <PageHeader eyebrow={fm.eyebrow} title={fm.title} description={description} />
      {form.status === "rejected" && !over && (
        <div role="status" className="rounded-md border border-danger-line bg-danger-soft px-4 py-3 text-sm text-danger-dark">
          <p className="font-semibold">{fm.returnedTitle}</p>
          {form.catatan && <p className="mt-1">{t.portal.processForm.hrNote(form.catatan)}</p>}
          <p className="mt-1">{fm.returnedBody}</p>
        </div>
      )}
      <ProfileForm profile={profile} masters={masters} searchLabels={searchLabels} readOnly={over || !form.editable} />
    </div>
  );
}
