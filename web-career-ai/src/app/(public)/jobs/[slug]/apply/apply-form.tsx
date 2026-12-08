"use client";

import Link from "next/link";
import { useMemo, useState, useTransition } from "react";
import { useForm, useWatch } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { Loader2 } from "lucide-react";
import { searchPositionsAction, submitApplicationAction } from "@/lib/actions/apply";
import { buildApplySchema, type ApplyValues } from "@/lib/schemas";
import { EDUCATION_LEVELS } from "@/lib/types";
import type { Province, SourceInfo } from "@/lib/services/masters";
import { Button, CheckboxCard, Field, Input, Select } from "@/components/ui";
import { FilePicker } from "@/components/file-picker";
import { ComboSelect } from "@/components/combo-select";
import { SearchSelect } from "@/components/search-select";
import { FormError } from "@/components/submit-button";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";

const empty = {
  email: "",
  phone: "",
  firstName: "",
  lastName: "",
  birthDate: "",
  domicile: "",
  sourceInfo: "",
  freshGraduate: false,
  lastEducation: "S1",
  yearsOfExperience: "",
  positionCode: "",
  positionExperience: "",
  lastCompany: "",
  cvFileName: "",
} as unknown as ApplyValues;

/** Candidate Profile Form (docs/brief/forms di api-portal-recruitment): 10 isian + tanggal lahir + persetujuan data. */
export function ApplyForm({ jobId, provinces, sources }: { jobId: string; provinces: Province[]; sources: SourceInfo[] }) {
  const { t } = useI18n();
  const a = t.apply;
  const fl = a.fields;
  const schema = useMemo(() => buildApplySchema(t.validation), [t]);
  const [serverError, setServerError] = useState<string>();
  const [pending, start] = useTransition();
  const [honeypot, setHoneypot] = useState("");

  const {
    register,
    handleSubmit,
    control,
    setValue,
    setError,
    clearErrors,
    formState: { errors },
  } = useForm<ApplyValues>({ resolver: zodResolver(schema), defaultValues: empty, mode: "onTouched" });

  const fresh = useWatch({ control, name: "freshGraduate" });
  const cvName = useWatch({ control, name: "cvFileName" });
  const domicile = useWatch({ control, name: "domicile" });
  const positionCode = useWatch({ control, name: "positionCode" });
  const positionOther = useWatch({ control, name: "positionExperience" });

  const submit = handleSubmit((values) => {
    setServerError(undefined);
    start(async () => {
      // File hanya bisa dikirim ke server action lewat FormData: isian sebagai JSON, CV sebagai file.
      const { cvFile, ...payload } = values;
      const form = new FormData();
      form.set("values", JSON.stringify(payload));
      if (cvFile instanceof File) form.set("cv", cvFile);
      const res = await submitApplicationAction(jobId, form, honeypot);
      if (res?.field === "sourceInfo") {
        // pilihan sudah dimuat ulang oleh server action: kandidat memilih lagi
        setValue("sourceInfo", "");
        setError("sourceInfo", { message: res.error }, { shouldFocus: true });
      } else if (res?.error) setServerError(res.error);
    });
  });

  return (
    <form onSubmit={submit} noValidate className="mt-6 space-y-6">
      {/* Honeypot: tidak terlihat manusia, sering diisi bot. */}
      <div aria-hidden className="absolute -left-[9999px]">
        <label>
          Website <input tabIndex={-1} autoComplete="off" value={honeypot} onChange={(e) => setHoneypot(e.target.value)} />
        </label>
      </div>

      <Section title={a.sections.contact}>
        <div className="grid gap-5 sm:grid-cols-2">
          <Field label={fl.firstName} htmlFor="firstName" error={errors.firstName?.message}>
            <Input id="firstName" autoComplete="given-name" aria-invalid={!!errors.firstName} {...register("firstName")} />
          </Field>
          <Field label={fl.lastName} htmlFor="lastName" optional error={errors.lastName?.message}>
            <Input id="lastName" autoComplete="family-name" {...register("lastName")} />
          </Field>
          <Field label={fl.email} htmlFor="email" error={errors.email?.message} hint={a.emailHint} className="sm:col-span-2">
            <Input id="email" type="email" autoComplete="email" aria-invalid={!!errors.email} {...register("email")} />
          </Field>
          <Field label={fl.phone} htmlFor="phone" error={errors.phone?.message}>
            <Input id="phone" type="tel" inputMode="tel" autoComplete="tel" placeholder="0812…" aria-invalid={!!errors.phone} {...register("phone")} />
          </Field>
          <Field label={fl.birthDate} htmlFor="birthDate" error={errors.birthDate?.message}>
            <Input id="birthDate" type="date" autoComplete="bday" aria-invalid={!!errors.birthDate} {...register("birthDate")} />
          </Field>
          <Field label={fl.domicile} htmlFor="domicile" error={errors.domicile?.message} className="sm:col-span-2">
            <ComboSelect
              id="domicile"
              options={provinces}
              value={domicile}
              onChange={(v) => setValue("domicile", v, { shouldValidate: true, shouldDirty: true })}
              invalid={!!errors.domicile}
            />
          </Field>
          <Field label={fl.sourceInfo} htmlFor="sourceInfo" error={errors.sourceInfo?.message} className="sm:col-span-2">
            <Select id="sourceInfo" aria-invalid={!!errors.sourceInfo} {...register("sourceInfo")}>
              <option value="">{t.common.choose}</option>
              {sources.map((s) => (
                <option key={s.kode} value={s.kode}>
                  {s.nama}
                </option>
              ))}
            </Select>
          </Field>
        </div>
      </Section>

      <Section title={a.sections.background}>
        <div className="grid gap-5 sm:grid-cols-2">
          <CheckboxCard
            className="sm:col-span-2"
            {...register("freshGraduate", {
              onChange: (e) => {
                if (e.target.checked) setValue("yearsOfExperience", "0", { shouldValidate: true });
              },
            })}
          >
            <span className="font-semibold text-heading">{fl.freshGraduate}</span>
            <span className="block text-muted">{fl.freshGraduateHint}</span>
          </CheckboxCard>
          <Field label={fl.lastEducation} htmlFor="lastEducation" error={errors.lastEducation?.message}>
            <Select id="lastEducation" aria-invalid={!!errors.lastEducation} {...register("lastEducation")}>
              {EDUCATION_LEVELS.map((l) => (
                <option key={l}>{l}</option>
              ))}
            </Select>
          </Field>
          <Field label={fl.yearsOfExperience} htmlFor="yearsOfExperience" error={errors.yearsOfExperience?.message}>
            <Input
              id="yearsOfExperience"
              inputMode="numeric"
              maxLength={2}
              placeholder="0"
              readOnly={fresh}
              className={cn(fresh && "bg-surface-muted text-muted")}
              aria-invalid={!!errors.yearsOfExperience}
              {...register("yearsOfExperience")}
            />
          </Field>
          <Field
            label={fl.positionExperience}
            htmlFor="positionExperience"
            optional={fresh}
            error={errors.positionExperience?.message}
            hint={fl.positionHint}
            className="sm:col-span-2"
          >
            {/* kode dari GET /posisi; tidak ada di daftar → "Pakai “…”" menyimpan teks yang diketik (posisi_pengalaman) */}
            <SearchSelect
              id="positionExperience"
              search={searchPositionsAction}
              value={positionCode}
              onChange={(v) => {
                setValue("positionCode", v, { shouldDirty: true });
                if (v) clearErrors("positionExperience");
              }}
              other={positionOther}
              // teks kosong = kandidat sedang mengetik ulang: jangan langsung tampilkan error
              onOther={(text) => setValue("positionExperience", text.slice(0, 100), { shouldValidate: !!text, shouldDirty: true })}
              invalid={!!errors.positionExperience}
            />
          </Field>
          <Field
            label={fl.lastCompany}
            htmlFor="lastCompany"
            optional={fresh}
            error={errors.lastCompany?.message}
            hint={fl.lastCompanyHint}
            className="sm:col-span-2"
          >
            <Input id="lastCompany" aria-invalid={!!errors.lastCompany} {...register("lastCompany")} />
          </Field>
        </div>
      </Section>

      <Section title={a.sections.cv}>
        <Field label={fl.cv} htmlFor="cv" error={errors.cvFileName?.message}>
          <FilePicker
            id="cv"
            kind="pdf"
            value={cvName}
            invalid={!!errors.cvFileName}
            onChange={(name, file) => {
              clearErrors("cvFileName");
              setValue("cvFileName", name, { shouldDirty: true });
              setValue("cvFile", file);
            }}
          />
        </Field>
      </Section>

      <CheckboxCard error={errors.consent?.message} {...register("consent")}>
        {a.consentPre}{" "}
        <Link href="/privacy" target="_blank" className="font-semibold text-teal-900 underline">
          {a.consentLink}
        </Link>{" "}
        {a.consentPost}
      </CheckboxCard>

      <FormError message={serverError} />
      <div className="space-y-3">
        <Button type="submit" variant="accent" size="lg" className="w-full" disabled={pending}>
          {pending && <Loader2 aria-hidden className="size-4 animate-spin" />}
          {pending ? a.submitting : a.submit}
        </Button>
        <p className="text-center text-[12.5px] text-muted">{a.footnote}</p>
      </div>
    </form>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="rounded-lg border border-line bg-white p-5 sm:p-6">
      <h2 className="mb-4 text-[15px] font-semibold">{title}</h2>
      {children}
    </section>
  );
}
