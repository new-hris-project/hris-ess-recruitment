"use client";

import { Fragment, useCallback, useEffect, useMemo, useState, useTransition, type ReactNode } from "react";
import { useRouter } from "next/navigation";
import { Loader2, Pencil, Plus, Trash2 } from "lucide-react";
import { deleteListRowAction, dependentMasterAction, saveDetailAction, saveListRowAction, submitFormAction, type ActionState } from "@/lib/actions/portal";
import { PROFILE_LISTS, type PortalMasters, type PortalProfile, type ProfileList, type Ref } from "@/lib/portal-types";
import { Button, DataList, type DataItem, Field, Input, MoneyInput, Panel, PanelHeader, Select, Textarea } from "@/components/ui";
import { ConfirmDialog } from "@/components/confirm-dialog";
import { SearchSelect } from "@/components/search-select";
import { ComboSelect, isLong } from "@/components/combo-select";
import { FormError } from "@/components/submit-button";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";
import { DETAIL_SECTIONS, LIST_FIELDS, LISTS, formatProblems, missingFieldLabel, type DependentList, type DetailSection, type FormField } from "./form-config";

type Values = Record<string, string>;
/** Bagian [key] punya isian yang belum di-Simpan. */
type OnDirty = (key: string, dirty: boolean) => void;

/** Nilai pilihan "Lainnya" di dropdown (tidak pernah dikirim ke API). */
const OTHER = "__other__";
type Row = { id: number } & Record<string, unknown>;

/**
 * Nilai API → teks isian ("" = kosong; ya/tidak = "1"/"0"). Angka dari API
 * bisa berbentuk desimal ("9000000.00", "172.0"); dirapikan ke bentuk yang
 * diketik kandidat supaya isian tidak terbaca berubah setelah disimpan.
 */
function toValue(v: unknown, type?: FormField["type"]): string {
  if (v === null || v === undefined) return "";
  if (typeof v === "boolean") return v ? "1" : "0";
  if (type === "number" || type === "money" || type === "year") {
    const n = Number(v);
    if (String(v).trim() !== "" && Number.isFinite(n)) return String(type === "number" ? n : Math.round(n));
  }
  return String(v);
}

/** Isian tampil: syarat ya/tidak ([FormField.showWhen]) dan syarat baris ([FormField.visibleWhen]). */
const isVisible = (f: FormField, values: Values) => (!f.showWhen || values[f.showWhen] === "1") && (!f.visibleWhen || f.visibleWhen(values));

const isRequired = (f: FormField, values: Values) => isVisible(f, values) && (!!f.required || !!f.requiredWhen?.(values));

/** Terisi: nilainya, atau teks "Lainnya" ([FormField.other]) bila nilainya tidak ada di daftar. */
const isFilled = (f: FormField, values: Values) => !!(values[f.key] ?? "").trim() || (!!f.other && !!(values[f.other] ?? "").trim());

/** Semua kunci isian bagian: isian dan pasangan teks "Lainnya"-nya. */
const sectionKeys = (fields: FormField[]) => fields.flatMap((f) => (f.other ? [f.key, f.other] : [f.key]));

/**
 * Nilai tersimpan bagian data diri; isian kosong yang punya nilai awal ([FormField.initial], mis. negara alamat = Indonesia)
 * diisi nilai awalnya.
 */
function detailValues(fields: FormField[], detail: Record<string, unknown> | null): Values {
  const values = Object.fromEntries(sectionKeys(fields).map((k) => [k, toValue(detail?.[k], fields.find((f) => f.key === k)?.type)]));
  for (const f of fields) if (f.initial && !values[f.key]) values[f.key] = f.initial;
  return values;
}

/** Nilai baru satu isian; isian yang bergantung padanya ([FormField.clears]) dikosongkan bila nilainya benar-benar berubah. */
function withChange(cur: Values, field: FormField, v: string): Values {
  const next = { ...cur, [field.key]: v };
  if (field.clears && (cur[field.key] ?? "") !== v) for (const k of field.clears) next[k] = "";
  return next;
}

/** Teks isian → nilai API. Isian yang disembunyikan dikirim kosong (API mengisi yang bawaan, mis. jenis kelamin ayah). */
function toPayload(fields: FormField[], values: Values) {
  const out: Record<string, unknown> = {};
  for (const f of fields) {
    const raw = isVisible(f, values) ? (values[f.key] ?? "").trim() : "";
    if (f.type === "yesno") {
      if (raw !== "") out[f.key] = raw === "1";
    } else if (f.type === "number" || f.type === "money" || f.type === "year") {
      out[f.key] = raw === "" ? null : Number(raw.replace(/[^\d.]/g, ""));
    } else {
      out[f.key] = raw === "" ? null : raw;
    }
    if (f.other) {
      const other = isVisible(f, values) && raw === "" ? (values[f.other] ?? "").trim() : "";
      out[f.other] = other === "" ? null : other;
    }
  }
  return out;
}

/**
 * `readOnly`: form tidak bisa diisi walau belum dikirim (tahapnya sudah lolos, atau proses seleksi selesai). `sections` / `lists`:
 * bagian yang tampil (default semua); `withSubmit` false = tanpa tombol kirim form lamaran (dipakai halaman data kandidat).
 */
export function ProfileForm({
  profile,
  masters,
  searchLabels,
  readOnly = false,
  sections,
  lists = LISTS,
  withSubmit = true,
}: {
  profile: PortalProfile;
  masters: PortalMasters;
  searchLabels: Record<string, string>;
  readOnly?: boolean;
  sections?: DetailSection["key"][];
  lists?: ProfileList[];
  withSubmit?: boolean;
}) {
  const locked = readOnly || !!profile.portal_submitted_at;
  // bagian yang isiannya belum di-Simpan: form tidak boleh dikirim dulu, karena yang terkirim hanya data yang sudah disimpan
  const [unsaved, setUnsaved] = useState<string[]>([]);
  const onDirty = useCallback((key: string, dirty: boolean) => {
    setUnsaved((cur) => (cur.includes(key) === dirty ? cur : dirty ? [...cur, key] : cur.filter((k) => k !== key)));
  }, []);
  return (
    <div className="space-y-6">
      {(!sections || sections.includes("general")) && <AccountPanel profile={profile} />}
      {DETAIL_SECTIONS.filter((s) => !sections || sections.includes(s.key)).map((s) => (
        <DetailSectionForm key={s.key} section={s} detail={profile.detail as Record<string, unknown> | null} masters={masters} searchLabels={searchLabels} locked={locked} onDirty={onDirty} />
      ))}
      {lists.map((l) => (
        <ListSection key={l} list={l} rows={profile[PROFILE_LISTS[l].key] as unknown as Row[]} masters={masters} locked={locked} onDirty={onDirty} />
      ))}
      {!locked && withSubmit && <SubmitPanel unsaved={unsaved} hasDetail={!!profile.detail} missing={missingRequired(profile, sections, lists)} unmarriedWithSpouse={unmarriedWithSpouse(profile, masters)} />}
    </div>
  );
}

/**
 * Isian wajib yang masih kosong di data yang sudah disimpan (label), dicek sebelum form dikirim: isian bagian data diri dan
 * isian wajib tiap baris daftar.
 */
function useMissingLabel() {
  const { t } = useI18n();
  return (key: string) => missingFieldLabel(t.portal.form, key);
}

function missingRequired(profile: PortalProfile, sections: DetailSection["key"][] | undefined, lists: ProfileList[]): string[] {
  const out: string[] = [];
  const detail = profile.detail as Record<string, unknown> | null;
  for (const s of DETAIL_SECTIONS.filter((x) => !sections || sections.includes(x.key))) {
    const values = Object.fromEntries(sectionKeys(s.fields).map((k) => [k, toValue(detail?.[k], s.fields.find((f) => f.key === k)?.type)]));
    for (const f of s.fields) if (isRequired(f, values) && !isFilled(f, values)) out.push(f.key);
  }
  for (const l of lists) {
    const rows = (profile[PROFILE_LISTS[l].key] as unknown as Row[]) ?? [];
    for (const row of rows) {
      const values = Object.fromEntries(LIST_FIELDS[l].map((f) => [f.key, toValue(row[f.key], f.type)]));
      for (const f of LIST_FIELDS[l]) if (isRequired(f, values) && !(values[f.key] ?? "").trim() && !out.includes(`${l}.${f.key}`)) out.push(`${l}.${f.key}`);
    }
  }
  return out;
}

/** Hubungan suami / istri (mst_hubungan). */
const SPOUSE = ["HB03", "HB04"];

/**
 * Status pernikahan "Belum Nikah" tetapi di keluarga ada suami / istri (data tersimpan): HRIS menolaknya, jadi form belum bisa
 * dikirim (API: unmarriedWithSpouse). Duda dan Janda tidak termasuk.
 */
function unmarriedWithSpouse(profile: PortalProfile, masters: PortalMasters): boolean {
  const status = masters.status_pernikahan.find((s) => s.kode === profile.detail?.kode_status_pernikahan);
  if (!status || !["belum nikah", "belum menikah", "belum kawin"].includes(status.nama.trim().toLowerCase())) return false;
  return (profile.families ?? []).some((f) => SPOUSE.includes(f.kode_hubungan ?? ""));
}

/** Nama, email & nomor HP dari lamaran (akun kandidat): hanya dibaca, diubah lewat HR. */
function AccountPanel({ profile }: { profile: PortalProfile }) {
  const { t } = useI18n();
  const fm = t.portal.form;
  const rows: [string, string][] = [
    [fm.accountFields.nama, [profile.nama_depan, profile.nama_belakang].filter(Boolean).join(" ")],
    [fm.accountFields.email, profile.email],
    [fm.accountFields.no_hp, profile.no_hp],
  ];
  return (
    <Panel>
      <PanelHeader title={fm.account} />
      <div className="space-y-3 px-5 py-5">
        <DataList columns={3} items={rows.map(([k, v]) => ({ key: k, label: k, value: v || "-" }))} />
        <p className="text-[12.5px] text-muted">{fm.accountHint}</p>
      </div>
    </Panel>
  );
}

// ---------------------------------------------------------------------------------------------------------------

function DetailSectionForm({
  section,
  detail,
  masters,
  searchLabels,
  locked,
  onDirty,
}: {
  section: DetailSection;
  detail: Record<string, unknown> | null;
  masters: PortalMasters;
  searchLabels: Record<string, string>;
  locked: boolean;
  onDirty: OnDirty;
}) {
  const { t } = useI18n();
  const fm = t.portal.form;
  const router = useRouter();
  const initial = useMemo(() => detailValues(section.fields, detail), [detail, section]);
  const [values, setValues] = useState<Values>(initial);
  // UAT 2026-12-02: dibandingkan dengan isian yang terakhir berhasil disimpan, bukan data API setelah refresh; API merapikan
  // sebagian isian (spasi, alamat KTP yang sama dikosongkan), sehingga "Tersimpan" tidak pernah muncul dan Simpan tetap aktif
  const [baseline, setBaseline] = useState<Values>(initial);
  const [state, setState] = useState<ActionState>();
  const [pending, start] = useTransition();
  const dirty = sectionKeys(section.fields).some((k) => (values[k] ?? "") !== (baseline[k] ?? ""));
  useEffect(() => onDirty(section.key, !locked && dirty), [onDirty, section.key, locked, dirty]);

  const save = () => {
    // UAT 52: isian wajib yang terlihat harus terisi sebelum bagian ini disimpan
    const empty = section.fields.filter((f) => isRequired(f, values) && !isFilled(f, values));
    if (empty.length) {
      setState({
        ok: false,
        error: fm.requiredBeforeSave(empty.map((f) => missingFieldLabel(fm, f.key)).join(", ")),
        fieldErrors: Object.fromEntries(empty.map((f) => [f.key, fm.requiredField])),
      } as ActionState);
      return;
    }
    // QA B32: nomor HP dan NIK KTP (WNI) dicek formatnya sebelum dikirim, sama dengan API
    const bad = formatProblems(section.fields.filter((f) => isVisible(f, values)), values, (detail?.kewarganegaraan as string | null | undefined) ?? null);
    if (Object.keys(bad).length) {
      setState({
        ok: false,
        error: fm.fixFormat,
        fieldErrors: Object.fromEntries(Object.entries(bad).map(([k, p]) => [k, p === "phone" ? fm.phoneFormat : p === "age" ? t.validation.age : fm.ktpFormat])),
      } as ActionState);
      return;
    }
    const sent = values;
    start(async () => {
      const res = await saveDetailAction(toPayload(section.fields, sent));
      setState(res);
      if (res?.ok) {
        setBaseline(sent);
        router.refresh();
      }
    });
  };

  const visible = section.fields.filter((f) => isVisible(f, values));

  return (
    <Panel>
      <PanelHeader title={fm.sections[section.key]} />
      <div className="px-5 py-5">
        {fm.sectionNotes[section.key] && <p className="mb-4 text-[13px] leading-relaxed text-muted">{fm.sectionNotes[section.key]}</p>}
        {locked ? (
          <ReadOnly fields={visible} values={values} detail={detail} masters={masters} searchLabels={searchLabels} />
        ) : (
          <form
            onSubmit={(e) => {
              e.preventDefault();
              save();
            }}
            className="space-y-5"
          >
            <div className="grid gap-5 sm:grid-cols-2">
              {visible.map((f, i) => (
                <Fragment key={f.key}>
                  {f.group && f.group !== visible[i - 1]?.group && <GroupHeading className="mt-1 border-t border-line-soft pt-6 sm:col-span-2">{fm.groups[f.group]}</GroupHeading>}
                  <FieldInput
                    idPrefix={section.key}
                    field={f}
                    required={isRequired(f, values)}
                    value={values[f.key] ?? ""}
                    onChange={(v) => setValues((cur) => withChange(cur, f, v))}
                    other={f.other ? (values[f.other] ?? "") : undefined}
                    onOtherChange={f.other ? (v) => setValues((cur) => ({ ...cur, [f.other!]: v })) : undefined}
                    parent={f.dependsOn ? (values[f.dependsOn.key] ?? "") : undefined}
                    masters={masters}
                    searchLabel={searchLabels[values[f.key]]}
                    error={state?.fieldErrors?.[f.key] ?? (f.other ? state?.fieldErrors?.[f.other] : undefined)}
                  />
                </Fragment>
              ))}
            </div>
            {/* di dekat tombol Simpan: bagian ini panjang, pesan di atas form tidak terlihat (UAT 2026-12-02) */}
            <FormError message={state?.ok ? undefined : state?.error} />
            <div className="flex items-center gap-3">
              <Button type="submit" disabled={pending || !dirty}>
                {pending && <Loader2 aria-hidden className="size-4 animate-spin" />}
                {pending ? fm.saving : fm.saveSection}
              </Button>
              {state?.ok && !dirty && (
                <span role="status" className="text-sm text-ok-dark">
                  {fm.saved}
                </span>
              )}
            </div>
          </form>
        )}
      </div>
    </Panel>
  );
}

/** Nama pilihan tersimpan; kontak darurat lama bisa memakai hubungan di luar `hubungan_darurat`, jadi dicari juga di `hubungan`. */
function masterName(masters: PortalMasters, master: NonNullable<FormField["master"]>, v: string): string {
  return (masters[master].find((r) => r.kode === v) ?? masters.hubungan.find((r) => r.kode === v))?.nama ?? v;
}

function GroupHeading({ children, className }: { children: ReactNode; className?: string }) {
  return <h3 className={cn("text-[13px] font-semibold tracking-[0.12em] text-heading uppercase", className)}>{children}</h3>;
}

/**
 * Isian bagian yang sudah dikirim / terkunci. Kelompok isian ([FormField.group]) tampil dengan judulnya; bila API mengirim
 * gabungannya (`<isian pertama>_lengkap`, mis. alamat_saat_ini_lengkap) kelompok itu cukup satu baris.
 */
function ReadOnly({
  fields,
  values,
  detail,
  masters,
  searchLabels,
}: {
  fields: FormField[];
  values: Values;
  detail: Record<string, unknown> | null;
  masters: PortalMasters;
  searchLabels: Record<string, string>;
}) {
  const { t, f: fmt } = useI18n();
  const fm = t.portal.form;
  const show = (field: FormField, v: string) => {
    const other = field.other ? (values[field.other] ?? "").trim() : "";
    if (!v && other) return `${other} (${fm.otherTag})`;
    if (!v) return "-";
    if (field.type === "yesno") return v === "1" ? fm.yes : fm.no;
    if (field.type === "choice") return fm.choices[field.key]?.[v] ?? v;
    if (field.dependsOn) return searchLabels[v] ?? v;
    if (field.type === "select" && field.master) return masterName(masters, field.master, v);
    if (field.type === "search") return searchLabels[v] ?? v;
    if (field.type === "date") return fmt.date(v);
    if (field.type === "month") return fmt.month(v);
    if (field.type === "money") return fmt.money(Number(v));
    return v;
  };
  // isian berurutan dengan kelompok yang sama jadi satu daftar
  const runs: { group?: string; fields: FormField[] }[] = [];
  for (const field of fields) {
    const last = runs[runs.length - 1];
    if (last && last.group === field.group) last.fields.push(field);
    else runs.push({ group: field.group, fields: [field] });
  }
  return (
    <div className="space-y-5">
      {runs.map((run) => {
        const full = run.group ? toValue(detail?.[`${run.fields[0].key}_lengkap`]) : "";
        return (
          <div key={run.fields[0].key} className="space-y-3">
            {run.group && <GroupHeading>{fm.groups[run.group]}</GroupHeading>}
            <DataList
              items={
                full
                  ? [{ key: run.fields[0].key, label: fm.fields[run.fields[0].key], value: full, wide: true }]
                  : run.fields.map((field) => ({ key: field.key, label: fm.fields[field.key], value: show(field, values[field.key] ?? ""), wide: field.wide }))
              }
            />
          </div>
        );
      })}
    </div>
  );
}

// ---------------------------------------------------------------------------------------------------------------

function FieldInput({
  idPrefix,
  field,
  required,
  value,
  onChange,
  masters,
  searchLabel,
  error,
  other,
  onOtherChange,
  parent,
}: {
  idPrefix: string;
  field: FormField;
  required?: boolean;
  value: string;
  onChange: (v: string) => void;
  masters: PortalMasters;
  searchLabel?: string;
  error?: string;
  /** Teks "Lainnya" ([FormField.other]); undefined = isian tanpa pilihan "Lainnya". */
  other?: string;
  onOtherChange?: (v: string) => void;
  /** Nilai isian induk pilihan bergantung ([FormField.dependsOn]). */
  parent?: string;
}) {
  const { t } = useI18n();
  const fm = t.portal.form;
  const id = `${idPrefix}-${field.key}`;
  const common = { id, "aria-invalid": !!error || undefined };
  // pilihan "Lainnya" di dropdown: tetap terbuka walau teksnya masih kosong
  const [otherMode, setOtherMode] = useState(!value && !!other);

  let control;
  switch (field.type) {
    case "textarea":
      control = <Textarea {...common} value={value} maxLength={field.max} placeholder={fm.placeholders[field.key]} onChange={(e) => onChange(e.target.value)} />;
      break;
    case "date":
      control = <Input {...common} type="date" className={cn(!value && "text-subtle")} value={value} onChange={(e) => onChange(e.target.value)} />;
      break;
    case "month":
      // browser tanpa isian bulan (mis. Safari desktop) menampilkan kotak teks: placeholder memberi contoh formatnya
      control = (
        <Input {...common} type="month" max={new Date().toISOString().slice(0, 7)} placeholder="YYYY-MM" value={value} onChange={(e) => onChange(e.target.value)} />
      );
      break;
    case "money":
      control = <MoneyInput {...common} value={value} placeholder="0" onValueChange={onChange} />;
      break;
    case "number":
    case "year":
      control = (
        <Input
          {...common}
          inputMode={field.type === "number" ? "decimal" : "numeric"}
          value={value}
          maxLength={field.type === "year" ? 4 : 16}
          onChange={(e) => onChange(e.target.value.replace(field.type === "number" ? /[^\d.]/g : /\D/g, ""))}
        />
      );
      break;
    case "yesno":
      control = (
        <div role="radiogroup" aria-labelledby={`${id}-label`} className="flex gap-2">
          {(["1", "0"] as const).map((v) => (
            <button
              key={v}
              type="button"
              role="radio"
              aria-checked={value === v}
              onClick={() => onChange(v)}
              className={cn(
                "h-10 min-w-20 rounded-md border px-4 text-sm font-medium",
                value === v ? "border-teal-900 bg-teal-50 text-teal-900" : "border-line-strong bg-white text-secondary hover:border-subtle",
              )}
            >
              {v === "1" ? fm.yes : fm.no}
            </button>
          ))}
        </div>
      );
      break;
    case "choice":
      control = (
        <div role="radiogroup" aria-labelledby={`${id}-label`} className="flex flex-wrap gap-2">
          {(field.options ?? []).map((v) => (
            <button
              key={v}
              type="button"
              role="radio"
              aria-checked={value === v}
              onClick={() => onChange(v)}
              className={cn(
                "h-10 rounded-md border px-4 text-sm font-medium",
                value === v ? "border-teal-900 bg-teal-50 text-teal-900" : "border-line-strong bg-white text-secondary hover:border-subtle",
              )}
            >
              {fm.choices[field.key]?.[v] ?? v}
            </button>
          ))}
        </div>
      );
      break;
    case "select":
      control = field.dependsOn ? (
        <DependentSelect id={id} dependsOn={field.dependsOn} parent={parent ?? ""} value={value} label={searchLabel} onChange={onChange} invalid={!!error} />
      ) : isLong(masters[field.master!]) ? (
        <ComboSelect id={id} options={masters[field.master!]} value={value} onChange={onChange} invalid={!!error} other={other} onOther={onOtherChange} />
      ) : (
        <>
          <Select
            {...common}
            value={onOtherChange && otherMode ? OTHER : value}
            onChange={(e) => {
              const v = e.target.value;
              setOtherMode(v === OTHER);
              onChange(v === OTHER ? "" : v);
              if (v !== OTHER) onOtherChange?.("");
            }}
          >
            <option value="">{fm.choose}</option>
            {masters[field.master!].map((r) => (
              <option key={r.kode} value={r.kode}>
                {r.nama}
              </option>
            ))}
            {onOtherChange && <option value={OTHER}>{fm.otherChoose}</option>}
          </Select>
          {onOtherChange && otherMode && (
            <>
              <Input
                className="mt-2"
                aria-label={`${fm.fields[field.key]}: ${fm.otherChoose}`}
                value={other ?? ""}
                maxLength={150}
                placeholder={fm.otherPlaceholder}
                autoFocus={!other}
                onChange={(e) => onOtherChange(e.target.value)}
              />
              <p className="mt-1 text-[12.5px] text-muted">{fm.otherNote}</p>
            </>
          )}
        </>
      );
      break;
    case "search":
      control = (
        <SearchSelect id={id} list={field.search!} value={value} label={searchLabel} onChange={onChange} invalid={!!error} other={other} onOther={onOtherChange} />
      );
      break;
    default:
      control = <Input {...common} value={value} maxLength={field.max} onChange={(e) => onChange(e.target.value)} placeholder={fm.placeholders[field.key]} />;
  }

  return (
    <Field label={fm.fields[field.key]} required={required} optional={!required} htmlFor={field.type === "yesno" || field.type === "choice" ? undefined : id} error={error} className={cn(field.wide && "sm:col-span-2")}>
      {(field.type === "yesno" || field.type === "choice") && <span id={`${id}-label`} className="sr-only">{fm.fields[field.key]}</span>}
      {control}
    </Field>
  );
}

/**
 * Pilihan dari master yang bergantung pada isian lain ([FormField.dependsOn], mis. kota/kabupaten per provinsi): semua baris
 * dimuat tiap nilai induk berubah; selama induknya kosong atau daftarnya dimuat, pilihan nonaktif dan nilai tersimpan tampil
 * dengan namanya ([label]).
 */
function DependentSelect({
  id,
  dependsOn,
  parent,
  value,
  label,
  onChange,
  invalid,
}: {
  id: string;
  dependsOn: NonNullable<FormField["dependsOn"]>;
  parent: string;
  value: string;
  label?: string;
  onChange: (v: string) => void;
  invalid?: boolean;
}) {
  const { list, param } = dependsOn;
  const [loaded, setLoaded] = useState<{ parent: string; rows: Ref[] }>();
  useEffect(() => {
    if (!parent) return;
    let live = true;
    dependentMasterAction({ list, param } as DependentList, parent)
      .catch(() => [] as Ref[])
      .then((rows) => {
        if (live) setLoaded({ parent, rows });
      });
    return () => {
      live = false;
    };
  }, [list, param, parent]);
  const rows = parent && loaded?.parent === parent ? loaded.rows : undefined;
  const options = rows ?? (value && label ? [{ kode: value, nama: label }] : []);
  return <ComboSelect id={id} options={options} value={value} onChange={onChange} invalid={invalid} disabled={!rows} limit={options.length} />;
}

// ---------------------------------------------------------------------------------------------------------------

function ListSection({ list, rows, masters, locked, onDirty }: { list: ProfileList; rows: Row[]; masters: PortalMasters; locked: boolean; onDirty: OnDirty }) {
  const { t, f: fmt } = useI18n();
  const fm = t.portal.form;
  const router = useRouter();
  const fields = LIST_FIELDS[list];
  const [editing, setEditing] = useState<number | "new" | null>(null);
  const [confirmDelete, setConfirmDelete] = useState<number | null>(null);
  const [error, setError] = useState<string>();
  const [pending, start] = useTransition();
  // daftar tampil langsung diperbarui dari hasil simpan / hapus; data server (refresh) menggantikannya begitu datang
  const [items, setItems] = useState<Row[]>(rows);
  const [source, setSource] = useState(rows);
  if (source !== rows) {
    setSource(rows);
    setItems(rows);
  }
  const saved = (row: Row) => {
    setItems((cur) => (cur.some((r) => r.id === row.id) ? cur.map((r) => (r.id === row.id ? row : r)) : [...cur, row]));
    setEditing(null);
  };

  const summary = (row: Row) => {
    const [first, second] = fields;
    const values = Object.fromEntries(fields.map((f) => [f.key, toValue(row[f.key], f.type)]));
    const label = (f: FormField) => {
      const v = values[f.key];
      if (!v || !isVisible(f, values)) return "";
      if (f.type === "yesno") return f.key === "masih_hidup" && v === "0" ? fm.passedAway : "";
      if (f.type === "month") return fmt.month(v);
      if (f.type === "date") return fmt.date(v);
      return f.type === "select" && f.master ? masterName(masters, f.master, v) : v;
    };
    return { title: label(first), meta: fields.slice(1).map(label).filter(Boolean).join(" · ") || label(second) };
  };

  // form terkunci: tiap baris jadi satu kotak berlabel; isian yang kosong tidak ditampilkan
  const details = (row: Row): DataItem[] => {
    const values = Object.fromEntries(fields.map((f) => [f.key, toValue(row[f.key], f.type)]));
    const text = (f: FormField) => {
      const v = values[f.key];
      if (!v || !isVisible(f, values)) return "";
      if (f.type === "yesno") return v === "1" ? fm.yes : fm.no;
      if (f.type === "month") return fmt.month(v);
      if (f.type === "date") return fmt.date(v);
      if (f.type === "money") return fmt.money(Number(v));
      return f.type === "select" && f.master ? masterName(masters, f.master, v) : v;
    };
    return fields
      .map((f, i) => ({ key: f.key, label: fm.fields[f.key], value: text(f), wide: i === 0 || f.wide, head: i === 0 }))
      .filter((item) => item.value);
  };

  return (
    <Panel>
      <PanelHeader
        title={fm.sections[list]}
        hint={t.portal.form.listHints[list]}
        action={
          !locked &&
          editing === null && (
            <Button type="button" variant="outline" size="sm" onClick={() => setEditing("new")}>
              <Plus aria-hidden className="size-4" /> {fm.add}
            </Button>
          )
        }
      />
      <FormError message={error} />
      {items.length === 0 && editing !== "new" && <p className="px-5 py-4 text-sm text-muted">{fm.noRows}</p>}
      {locked && items.length > 0 && (
        <div className="space-y-4 px-5 py-5">
          {items.map((row) => (
            <DataList key={row.id} items={details(row)} />
          ))}
        </div>
      )}
      {!locked && (
        <ul className="divide-y divide-line-soft">
          {items.map((row) =>
            editing === row.id ? (
              <li key={row.id} className="px-5 py-4">
                <RowEditor list={list} row={row} masters={masters} onDirty={onDirty} onSaved={saved} onCancel={() => setEditing(null)} />
              </li>
            ) : (
              <li key={row.id} className="flex items-start gap-3 px-5 py-3">
                <div className="min-w-0 flex-1">
                  <p className="font-semibold text-heading">{summary(row).title}</p>
                  <p className="text-sm break-words text-muted">{summary(row).meta}</p>
                </div>
                {editing === null && (
                  <div className="flex shrink-0 gap-1">
                    <Button type="button" variant="ghost" size="sm" aria-label={fm.edit} onClick={() => setEditing(row.id)}>
                      <Pencil aria-hidden className="size-4" />
                    </Button>
                    <Button type="button" variant="ghost" size="sm" aria-label={fm.delete} disabled={pending} onClick={() => setConfirmDelete(row.id)}>
                      <Trash2 aria-hidden className="size-4" />
                    </Button>
                  </div>
                )}
              </li>
            ),
          )}
          {editing === "new" && (
            <li className="px-5 py-4">
              <RowEditor list={list} masters={masters} onDirty={onDirty} onSaved={saved} onCancel={() => setEditing(null)} />
            </li>
          )}
        </ul>
      )}
      <ConfirmDialog
        open={confirmDelete !== null}
        message={fm.deleteConfirm}
        confirmLabel={fm.delete}
        cancelLabel={fm.cancel}
        onCancel={() => setConfirmDelete(null)}
        onConfirm={() => {
          const id = confirmDelete!;
          setConfirmDelete(null);
          start(async () => {
            const res = await deleteListRowAction(list, id);
            setError(res?.ok ? undefined : res?.error);
            if (res?.ok) setItems((cur) => cur.filter((r) => r.id !== id));
            router.refresh();
          });
        }}
      />
    </Panel>
  );
}

function RowEditor({
  list,
  row,
  masters,
  onDirty,
  onSaved,
  onCancel,
}: {
  list: ProfileList;
  row?: Row;
  masters: PortalMasters;
  onDirty: OnDirty;
  onSaved: (row: Row) => void;
  onCancel: () => void;
}) {
  const { t } = useI18n();
  const fm = t.portal.form;
  const router = useRouter();
  const fields = LIST_FIELDS[list];
  const [first] = useState<Values>(() => Object.fromEntries(fields.map((f) => [f.key, row ? toValue(row[f.key], f.type) : (f.initial ?? "")])));
  const [values, setValues] = useState<Values>(first);
  const dirty = fields.some((f) => (values[f.key] ?? "") !== (first[f.key] ?? ""));
  useEffect(() => {
    onDirty(list, dirty);
    return () => onDirty(list, false);
  }, [onDirty, list, dirty]);
  const [state, setState] = useState<ActionState>();
  const [pending, start] = useTransition();
  const firstMissing = fields.find((f) => isRequired(f, values) && !(values[f.key] ?? "").trim());

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        // QA B32: nomor HP referensi dicek formatnya sebelum dikirim, sama dengan API
        const bad = formatProblems(fields, values);
        if (Object.keys(bad).length) {
          setState({ ok: false, error: fm.fixFormat, fieldErrors: Object.fromEntries(Object.keys(bad).map((k) => [k, fm.phoneFormat])) } as ActionState);
          return;
        }
        start(async () => {
          const res = await saveListRowAction(list, row?.id ?? null, toPayload(fields, values));
          setState(res);
          if (res?.ok) {
            // baris dari API langsung tampil; tanpa baris (respons tak terbaca) cukup tutup, refresh menyusul
            if (res.row) onSaved(res.row as Row);
            else onCancel();
            router.refresh();
          }
        });
      }}
      className="space-y-4 rounded-md border border-line bg-surface p-4"
    >
      <FormError message={state?.error} />
      <div className="grid gap-4 sm:grid-cols-2">
        {fields.filter((f) => isVisible(f, values)).map((f) => (
          <FieldInput
            key={f.key}
            idPrefix={`${list}-${row?.id ?? "new"}`}
            field={f}
            required={isRequired(f, values)}
            value={values[f.key] ?? ""}
            onChange={(v) => setValues((cur) => withChange(cur, f, v))}
            parent={f.dependsOn ? (values[f.dependsOn.key] ?? "") : undefined}
            masters={masters}
            error={state?.fieldErrors?.[f.key]}
          />
        ))}
      </div>
      <div className="flex gap-2">
        <Button type="submit" size="sm" disabled={pending || !!firstMissing}>
          {pending && <Loader2 aria-hidden className="size-4 animate-spin" />}
          {fm.saveRow}
        </Button>
        <Button type="button" variant="ghost" size="sm" onClick={onCancel}>
          {fm.cancel}
        </Button>
      </div>
    </form>
  );
}

// ---------------------------------------------------------------------------------------------------------------

function SubmitPanel({ unsaved, hasDetail, missing, unmarriedWithSpouse }: { unsaved: string[]; hasDetail: boolean; missing: string[]; unmarriedWithSpouse: boolean }) {
  const { t } = useI18n();
  const fm = t.portal.form;
  const label = useMissingLabel();
  const blocked = unsaved.length ? fm.unsavedBeforeSubmit(unsaved.map((k) => fm.sections[k as keyof typeof fm.sections]).join(", ")) : !hasDetail ? fm.missingDetail : missing.length ? fm.missingRequired(missing.map(label).join(", ")) : unmarriedWithSpouse ? fm.unmarriedWithSpouse : undefined;
  const router = useRouter();
  const [confirming, setConfirming] = useState(false);
  const [error, setError] = useState<string>();
  const [pending, start] = useTransition();

  return (
    <div className="space-y-3 rounded-lg border border-palm-100 bg-white p-5">
      <FormError message={error} />
      {/* belum lengkap = petunjuk, bukan kesalahan: tidak memakai warna merah */}
      {!error && blocked && (
        <p role="status" className="rounded-md border border-warn-line bg-warn-soft px-3 py-2 text-sm text-warn-dark">
          {blocked}
        </p>
      )}
      <Button type="button" variant="accent" size="lg" disabled={pending || !!blocked} onClick={() => setConfirming(true)}>
        {pending && <Loader2 aria-hidden className="size-4 animate-spin" />}
        {fm.submit}
      </Button>
      <ConfirmDialog
        open={confirming}
        message={fm.submitConfirm}
        confirmLabel={fm.submit}
        cancelLabel={fm.cancel}
        onCancel={() => setConfirming(false)}
        onConfirm={() => {
          setConfirming(false);
          start(async () => {
            const res = await submitFormAction();
            if (res?.ok) router.refresh();
            else setError(res?.error);
          });
        }}
      />
    </div>
  );
}
