"use client";

import { useActionState, useState } from "react";
import { resubmitFormAction } from "@/lib/actions/portal";
import type { PortalProfile, ResubmitForm } from "@/lib/portal-types";
import type { Province } from "@/lib/services/masters";
import { CheckboxCard, Field, Input } from "@/components/ui";
import { ComboSelect } from "@/components/combo-select";
import { FormError, SubmitButton } from "@/components/submit-button";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";

/**
 * Isian form profil kandidat yang dikirim ulang (POST /portal/forms/{jenis_form}/submit), terisi dari GET /portal.
 * Isian dikontrol supaya tidak kembali ke nilai awal saat API menolak.
 */
export function ResubmitFormFields({
  jenis,
  profile,
  provinces,
}: {
  jenis: ResubmitForm;
  profile: PortalProfile;
  provinces: Province[];
}) {
  const { t } = useI18n();
  const fl = t.apply.fields;
  const [state, action] = useActionState(resubmitFormAction.bind(null, jenis), undefined);
  const [values, setValues] = useState({
    nama_depan: profile.nama_depan ?? "",
    nama_belakang: profile.nama_belakang ?? "",
    no_hp: profile.no_hp ?? "",
    kode_domisili: profile.kode_domisili ?? "",
    tahun_pengalaman: profile.tahun_pengalaman == null ? "" : String(Number(profile.tahun_pengalaman)),
  });
  const [fresh, setFresh] = useState(!!profile.is_fresh_graduate);
  const set = (key: keyof typeof values) => (e: { target: { value: string } }) => setValues((v) => ({ ...v, [key]: e.target.value }));
  const err = state?.fieldErrors ?? {};
  const error = state?.error;

  return (
    <form action={action} className="space-y-5">
      <FormError message={error} />
      <div className="grid gap-5 sm:grid-cols-2">
        <Field required label={fl.firstName} htmlFor="nama_depan" error={err.nama_depan}>
          <Input id="nama_depan" name="nama_depan" autoComplete="given-name" required maxLength={100} value={values.nama_depan} onChange={set("nama_depan")} aria-invalid={!!err.nama_depan} />
        </Field>
        <Field label={fl.lastName} htmlFor="nama_belakang" optional error={err.nama_belakang}>
          <Input id="nama_belakang" name="nama_belakang" autoComplete="family-name" maxLength={100} value={values.nama_belakang} onChange={set("nama_belakang")} />
        </Field>
        <Field required label={fl.phone} htmlFor="no_hp" error={err.no_hp}>
          <Input id="no_hp" name="no_hp" type="tel" inputMode="tel" autoComplete="tel" placeholder="0812…" required maxLength={20} value={values.no_hp} onChange={set("no_hp")} aria-invalid={!!err.no_hp} />
        </Field>
        <Field required label={fl.domicile} htmlFor="kode_domisili" error={err.kode_domisili}>
          <ComboSelect id="kode_domisili" name="kode_domisili" options={provinces} value={values.kode_domisili} onChange={(v) => setValues((cur) => ({ ...cur, kode_domisili: v }))} invalid={!!err.kode_domisili} />
        </Field>
        <CheckboxCard className="sm:col-span-2" name="is_fresh_graduate" value="1" checked={fresh} onChange={(e) => setFresh(e.target.checked)} error={err.is_fresh_graduate}>
          <span className="font-semibold text-heading">{fl.freshGraduate}</span>
          <span className="block text-muted">{fl.freshGraduateHint}</span>
        </CheckboxCard>
        <Field required label={fl.yearsOfExperience} htmlFor="tahun_pengalaman" error={err.tahun_pengalaman}>
          <Input
            id="tahun_pengalaman"
            name="tahun_pengalaman"
            inputMode="decimal"
            maxLength={5}
            placeholder="0"
            readOnly={fresh}
            className={cn(fresh && "bg-surface-muted text-muted")}
            value={fresh ? "0" : values.tahun_pengalaman}
            onChange={set("tahun_pengalaman")}
            aria-invalid={!!err.tahun_pengalaman}
          />
        </Field>
      </div>
      <div className="flex justify-end">
        <SubmitButton>{t.portal.resubmit.submit}</SubmitButton>
      </div>
    </form>
  );
}
