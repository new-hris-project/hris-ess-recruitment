"use client";

import { useEffect, useState, useTransition, type ReactNode } from "react";
import { useRouter } from "next/navigation";
import { CheckCircle2, Loader2, ScanText } from "lucide-react";
import {
  saveDocumentDataAction,
  searchMasterAction,
  uploadDocumentAction,
} from "@/lib/actions/portal";
import type { AdminDocument, PortalMasters } from "@/lib/portal-types";
import {
  nikValid,
  parseDocuments,
  readDocumentTexts,
} from "@/lib/document-ocr";
import {
  cityKey,
  DOC_FIELDS,
  NO_OCR,
  type DocField,
} from "@/lib/document-fields";
import { Button, DataList, Field, Input, Select } from "@/components/ui";
import { FilePicker } from "@/components/file-picker";
import { FormError } from "@/components/submit-button";
import { SearchSelect } from "@/components/search-select";
import { ComboSelect, isLong } from "@/components/combo-select";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";

type Values = Record<string, string>;
type Masters = Pick<
  PortalMasters,
  "jenis_kelamin" | "agama" | "status_pernikahan" | "negara" | "bank"
>;

const toValues = (data: AdminDocument["data"]): Values =>
  Object.fromEntries(
    Object.entries(data ?? {}).map(([k, v]) => [
      k,
      v === null || v === undefined ? "" : String(v),
    ]),
  );

/**
 * A file picked (and what was typed for it) but not uploaded yet, per document. Uploading one card refreshes the portal layout,
 * which mounts every card again: without this, the files picked on the other cards were gone (QA B59).
 */
const PICKED = new Map<number, { file: File; values: Values }>();

/**
 * Unggah satu dokumen administrasi. Dokumen yang punya isian (KTP, KK, NPWP, rekening, BPJS, transkrip, akta nikah) dibaca
 * otomatis di browser setelah file dipilih; hasilnya mengisi form yang tetap bisa diperbaiki kandidat. Data yang sudah
 * tersimpan bisa diperbaiki tanpa mengganti file. `editable` false (sudah disetujui / ditutup) = hanya tampil.
 * NPWP: kandidat memilih WNI / WNA dulu. WNI mengunggah KTP (NIK = NPWP, dibaca dari KTP), WNA mengunggah kartu NPWP.
 */
export function DocumentUpload({
  requestId,
  doc,
  masters,
  kotaLabel,
  ktpNik,
  editable,
  fileOnly,
  children,
}: {
  requestId: number;
  doc: AdminDocument;
  masters: Masters;
  /** nama kota tersimpan (tempat lahir KTP), untuk kotak cari */
  kotaLabel?: string;
  /** NIK dari data KTP yang tersimpan: NPWP seorang WNI */
  ktpNik?: string;
  editable: boolean;
  /** tanpa isian (mis. transkrip saat IPK sudah ada di profil) */
  fileOnly?: boolean;
  /** info dokumen (nama, status, keterangan, file tersimpan) di kolom kiri */
  children: ReactNode;
}) {
  const { t, f: fmt } = useI18n();
  const d = t.portal.documents;
  const router = useRouter();
  const fields = fileOnly ? [] : (DOC_FIELDS[doc.kode_dokumen] ?? []);
  const [file, setFile] = useState<File | undefined>(() => PICKED.get(doc.id)?.file);
  const [values, setValues] = useState<Values>(() => PICKED.get(doc.id)?.values ?? toValues(doc.data));
  useEffect(() => {
    if (file) PICKED.set(doc.id, { file, values });
    else PICKED.delete(doc.id);
  }, [doc.id, file, values]);
  const [read, setRead] = useState<{
    state: "idle" | "reading" | "done" | "failed";
    pct: number;
  }>({ state: "idle", pct: 0 });
  // kota yang terbaca dari KTP (teks): kotak cari diisi teks itu dan dipasang ulang supaya kandidat memilih dari daftar
  const [kotaText, setKotaText] = useState<string>();
  const [run, setRun] = useState(0);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string>();
  // tanda "Tersimpan" sebentar setelah unggah / simpan data berhasil
  const [saved, setSaved] = useState(false);
  const [pending, start] = useTransition();

  // an edited field drops its error: typed back to the saved value, the save button is off and the old error would stay
  const set = (key: string, value: string) => {
    setValues((v) => ({ ...v, [key]: value }));
    setErrors(({ [key]: _, ...rest }) => rest);
    setError(undefined);
  };

  const npwp = doc.kode_dokumen === "NPWP";
  const citizenship = values.warga_negara ?? "";

  const pick = async (f: File, wn = citizenship) => {
    setFile(f);
    setError(undefined);
    if (!fields.length || NO_OCR.has(doc.kode_dokumen)) return;
    // NPWP seorang WNI = NIK di KTP yang diunggah, jadi file-nya dibaca sebagai KTP
    const ktpAsNpwp = npwp && wn === "WNI";
    const kode = ktpAsNpwp ? "KTP" : doc.kode_dokumen;
    setRead({ state: "reading", pct: 0 });
    try {
      // berhenti membaca begitu semua isian wajib terisi (KTP: NIK harus cocok dengan tanggal lahir, dicek parseDocuments)
      const enough = (texts: string[]) => {
        const parsed = parseDocuments(kode, texts, masters);
        if (ktpAsNpwp) return nikValid(parsed);
        return (
          fields.every(
            (x) =>
              !x.required ||
              x.type === "kota" ||
              x.type === "citizenship" ||
              !!parsed[x.key],
          ) &&
          (kode !== "KTP" || nikValid(parsed))
        );
      };
      const texts = await readDocumentTexts(
        f,
        (p) => setRead({ state: "reading", pct: Math.round(p * 100) }),
        enough,
      );
      const { tempat_lahir_text, ...all } = parseDocuments(
        kode,
        texts,
        masters,
      );
      const parsed = ktpAsNpwp ? { no_npwp: all.nik ?? "" } : all;
      // yang terbaca menggantikan isian; yang tidak terbaca membiarkan isian lama
      setValues((v) => ({
        ...v,
        ...Object.fromEntries(Object.entries(parsed).filter(([, x]) => x)),
      }));
      // tempat lahir: dipilih otomatis bila namanya persis ada di master kota; selain itu kandidat memilih dari daftar
      if (tempat_lahir_text && !ktpAsNpwp) {
        const rows = await searchMasterAction(
          "kota",
          cityKey(tempat_lahir_text),
        ).catch(() => []);
        const hit = rows.find(
          (r) => cityKey(r.nama) === cityKey(tempat_lahir_text),
        );
        setKotaText(hit ? hit.nama : tempat_lahir_text);
        set("tempat_lahir", hit ? hit.kode : "");
      }
      setRun((n) => n + 1);
      setRead({ state: "done", pct: 100 });
    } catch {
      setRead({ state: "failed", pct: 0 });
    }
  };

  // NPWP: ganti WNI / WNA. Nomornya dari sumber lain (KTP vs kartu NPWP): WNI diisi NIK KTP yang tersimpan, selain itu
  // dikosongkan; file yang sudah dipilih dibaca ulang sesuai pilihan.
  const choose = (wn: string) => {
    if (wn === citizenship) return;
    setValues((v) => ({
      ...v,
      warga_negara: wn,
      no_npwp:
        wn === "WNI" && ktpNik ? ktpNik : citizenship ? "" : (v.no_npwp ?? ""),
    }));
    setErrors(({ warga_negara: _, ...rest }) => rest);
    setRead({ state: "idle", pct: 0 });
    if (file) pick(file, wn);
  };

  const missing = fields
    .filter((f) => f.required && !values[f.key]?.trim())
    .map((f) => f.key);
  // per isian: urutan kunci dari server bisa berbeda dengan urutan pengisian
  const savedValues = toValues(doc.data);
  const dirty = fields.some((f) => (values[f.key] ?? "") !== (savedValues[f.key] ?? ""));
  const canSubmit =
    editable &&
    !pending &&
    read.state !== "reading" &&
    // isian wajib yang kosong tidak mematikan tombol: saat diklik, isian itu ditandai (sebelumnya tombol abu-abu tanpa penjelasan)
    (file ? true : fields.length > 0 && doc.has_file && dirty);

  const submit = () => {
    if (missing.length) {
      setErrors(Object.fromEntries(missing.map((k) => [k, t.portal.form.requiredField])));
      setError(t.portal.form.requiredBeforeSave(missing.map((k) => d.fields[k] ?? k).join(", ")));
      return;
    }
    start(async () => {
      const data = Object.fromEntries(
        fields.map((f) => [f.key, values[f.key] ?? ""]),
      );
      let res;
      if (file) {
        const form = new FormData();
        form.set("file", file);
        if (fields.length) form.set("data", JSON.stringify(data));
        res = await uploadDocumentAction(requestId, doc.id, form);
      } else {
        res = await saveDocumentDataAction(requestId, doc.id, data);
      }
      if (res?.ok) {
        setSaved(true);
        setTimeout(() => setSaved(false), 4000);
        setFile(undefined);
        setErrors({});
        setError(undefined);
        setRead({ state: "idle", pct: 0 });
        router.refresh();
      } else {
        setErrors(res?.fieldErrors ?? {});
        setError(res?.error);
      }
    });
  };

  const control = (f: DocField) => {
    const id = `doc-${doc.id}-${f.key}`;
    const value = values[f.key] ?? "";
    const common = {
      id,
      disabled: !editable || pending,
      "aria-invalid": errors[f.key] ? true : undefined,
    };
    const options = (list: { kode: string; nama: string }[]) =>
      isLong(list) ? (
        <ComboSelect id={id} options={list} value={value} onChange={(v) => set(f.key, v)} invalid={!!errors[f.key]} disabled={common.disabled} />
      ) : (
      <Select
        {...common}
        value={value}
        onChange={(e) => set(f.key, e.target.value)}
      >
        <option value="">{d.choose}</option>
        {list.map((r) => (
          <option key={r.kode} value={r.kode}>
            {r.nama}
          </option>
        ))}
      </Select>
    );
    switch (f.type) {
      case "date":
        return (
          <Input
            {...common}
            type="date"
            value={value}
            onChange={(e) => set(f.key, e.target.value)}
          />
        );
      case "digits":
        return (
          <Input
            {...common}
            inputMode="numeric"
            autoComplete="off"
            value={value}
            onChange={(e) =>
              set(f.key, e.target.value.replace(/[^\d .\-]/g, ""))
            }
          />
        );
      case "gpa":
        return (
          <Input
            {...common}
            inputMode="decimal"
            value={value}
            onChange={(e) => set(f.key, e.target.value.replace(",", "."))}
          />
        );
      case "gender":
        return options(masters.jenis_kelamin);
      case "agama":
      case "status_pernikahan":
      case "negara":
      case "bank":
        return options(masters[f.type]);
      case "citizenship":
        return (
          <Input {...common} value={d.citizenshipOption[value] ?? value} readOnly />
        );
      case "kota":
        return editable ? (
          <SearchSelect
            key={run}
            id={id}
            list="kota"
            value={value}
            label={kotaText ?? kotaLabel}
            onChange={(v) => set(f.key, v)}
            invalid={!!errors[f.key]}
          />
        ) : (
          <Input {...common} value={kotaLabel ?? value} readOnly />
        );
      default:
        return (
          <Input
            {...common}
            value={value}
            onChange={(e) => set(f.key, e.target.value)}
          />
        );
    }
  };

  const showForm = fields.length > 0 && (file || doc.has_file || doc.data);
  // pilihan WNI / WNA tampil di atas pemilih file; di form data hanya saat tidak bisa diubah
  const gridFields = fields.filter((f) => f.type !== "citizenship" || !editable);
  const busy = pending || read.state === "reading";
  // error API untuk isian yang tidak ada di form ini (mis. API belum versi terbaru): tetap ditampilkan supaya penyebabnya terlihat
  const known = new Set(fields.map((f) => f.key));
  const otherErrors = Object.entries(errors).filter(([k]) => !known.has(k));
  const errorBox = (
    <div className="space-y-1">
      {saved && (
        <p
          className="flex items-center gap-1.5 text-[13px] font-medium text-ok-dark"
          role="status"
        >
          <CheckCircle2 aria-hidden className="size-4" /> {d.saved}
        </p>
      )}
      <FormError message={error} />
      {otherErrors.map(([k, message]) => (
        <p key={k} className="text-[12.5px] text-danger-dark">
          {d.fields[k] ?? k.replace(/_/g, " ")}: {message}
        </p>
      ))}
    </div>
  );
  const button = editable && (file || (fields.length > 0 && doc.has_file)) && (
    <Button type="button" size="sm" onClick={submit} disabled={!canSubmit}>
      {pending && <Loader2 aria-hidden className="size-4 animate-spin" />}
      {file
        ? fields.length
          ? d.uploadAndSave
          : doc.has_file
            ? d.replace
            : d.upload
        : d.saveData}
    </Button>
  );

  // hanya dibaca (sudah disetujui / ditutup): data sebagai kotak bergaris, bukan isian yang dimatikan
  if (!editable) {
    const shown = (f: DocField) => {
      const v = values[f.key]?.trim();
      if (!v) return "-";
      const name = (list: { kode: string; nama: string }[]) => list.find((r) => r.kode === v)?.nama ?? v;
      switch (f.type) {
        case "date":
          return fmt.date(v);
        case "gender":
          return name(masters.jenis_kelamin);
        case "agama":
        case "status_pernikahan":
        case "negara":
        case "bank":
          return name(masters[f.type]);
        case "citizenship":
          return d.citizenshipOption[v] ?? v;
        case "kota":
          return kotaLabel ?? v;
        default:
          return v;
      }
    };
    return (
      <div className="space-y-4">
        <div className="text-sm">{children}</div>
        {showForm && (
          <DataList
            items={fields.map((f) => ({ key: f.key, label: d.fields[f.key] ?? f.key, value: shown(f), wide: f.wide }))}
          />
        )}
      </div>
    );
  }

  // info dokumen | pilih file berdampingan; form data selebar baris di bawahnya
  return (
    <div className="grid gap-x-6 gap-y-3 sm:grid-cols-[minmax(0,1fr)_280px]">
      <div className="min-w-0 text-sm">{children}</div>
      <div className="space-y-2">
        {npwp && editable && (
          <fieldset className="space-y-1.5">
            <legend className="mb-1.5 text-[13px] font-semibold text-heading">
              {d.citizenship}
            </legend>
            <div className="grid grid-cols-2 gap-2">
              {["WNI", "WNA"].map((wn) => (
                <label
                  key={wn}
                  className={cn(
                    "flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm",
                    citizenship === wn
                      ? "border-teal-700 bg-teal-50 font-medium text-teal-900"
                      : "border-line bg-surface text-body",
                    busy && "cursor-not-allowed opacity-70",
                  )}
                >
                  <input
                    type="radio"
                    name={`doc-${doc.id}-warga_negara`}
                    value={wn}
                    checked={citizenship === wn}
                    onChange={() => choose(wn)}
                    disabled={busy}
                    className="size-4 accent-teal-900"
                  />
                  {d.citizenshipOption[wn] ?? wn}
                </label>
              ))}
            </div>
            <p className="text-[12.5px] text-muted">
              {citizenship ? d.npwpFile[citizenship] : d.citizenshipFirst}
            </p>
            {errors.warga_negara && (
              <p className="text-[12.5px] text-danger-dark">
                {errors.warga_negara}
              </p>
            )}
          </fieldset>
        )}
        {editable && (
          <FilePicker
            id={`doc-${requestId}-${doc.id}`}
            kind="document"
            value={file?.name}
            onChange={(_, f) => pick(f)}
            disabled={busy || (npwp && !citizenship)}
          />
        )}
        {read.state === "reading" && (
          <p className="flex items-center gap-2 text-[13px] text-muted">
            <Loader2 aria-hidden className="size-4 animate-spin" />{" "}
            {d.reading(read.pct)}
          </p>
        )}
        {!showForm && (
          <>
            {errorBox}
            {button}
          </>
        )}
      </div>

      {showForm && (
        <div className="space-y-3 sm:col-span-2">
          {read.state === "done" && (
            <p className="flex items-center gap-2 rounded-md bg-teal-50 px-3 py-2 text-[13px] text-teal-900">
              <ScanText aria-hidden className="size-4 shrink-0" /> {d.readDone}
            </p>
          )}
          {read.state === "failed" && (
            <p className="rounded-md bg-warn-soft px-3 py-2 text-[13px] text-warn-dark">
              {d.readFailed}
            </p>
          )}
          <fieldset className="rounded-md border border-line px-4 pt-2 pb-4">
            <legend className="px-1 text-[13px] font-semibold text-heading">
              {d.dataTitle}
            </legend>
            {editable && (
              <p className="mb-3 text-[12.5px] text-muted">{d.dataHint}</p>
            )}
            <div className="grid gap-x-4 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
              {gridFields.map((f) => (
                <Field
                  key={f.key}
                  label={
                    npwp && f.key === "no_npwp" && citizenship === "WNI"
                      ? d.npwpFromKtp
                      : (d.fields[f.key] ?? f.key)
                  }
                  required={f.required && editable}
                  htmlFor={`doc-${doc.id}-${f.key}`}
                  error={errors[f.key]}
                  className={cn(f.wide && "col-span-full")}
                >
                  {control(f)}
                  {f.type === "kota" &&
                    kotaText &&
                    !value(values, f.key) &&
                    editable && (
                      <p className="text-[12.5px] text-muted">
                        {d.birthPlaceRead(kotaText)}
                      </p>
                    )}
                </Field>
              ))}
            </div>
          </fieldset>
          {(error || button) && (
            <div className="flex flex-wrap items-center justify-end gap-3">
              {errorBox}
              {button}
            </div>
          )}
        </div>
      )}
    </div>
  );
}

const value = (values: Values, key: string) => values[key]?.trim();
