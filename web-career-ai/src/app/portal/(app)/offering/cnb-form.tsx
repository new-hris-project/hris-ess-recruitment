"use client";

import { useMemo, useState, useTransition, type ReactNode } from "react";
import { useRouter } from "next/navigation";
import { Loader2, Plus, Trash2 } from "lucide-react";
import { deletePayslipAction, saveCnbAction, submitCnbAction } from "@/lib/actions/portal";
import type { CnbComponentDef, CnbItem, PortalCnb, Ref } from "@/lib/portal-types";
import { Button, DataList, Field, Input, MoneyInput, Select, Textarea } from "@/components/ui";
import { ConfirmDialog } from "@/components/confirm-dialog";
import { FormError } from "@/components/submit-button";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";

const SIDES = ["current", "expected"] as const;
type Side = (typeof SIDES)[number];
type Cell = { basis: string; jumlah: string; ya_tidak: string; hari: string; keterangan: string; tenor_tahun: string; nama: string };
const EMPTY: Cell = { basis: "", jumlah: "", ya_tidak: "", hari: "", keterangan: "", tenor_tahun: "", nama: "" };
const HEADER = ["kode_tipe_ptkp", "posisi_saat_ini", "perusahaan_saat_ini", "thp_saat_ini", "thp_diharapkan"] as const;

const str = (v: unknown) => (v === null || v === undefined ? "" : typeof v === "boolean" ? (v ? "1" : "0") : String(Math.round(Number(v)) === Number(v) ? Number(v) : v));
const num = (s: string) => (s.trim() === "" ? null : Number(s.replace(/[^\d.]/g, "")));

/** Form C&B (PUT /portal/cnb, POST /portal/cnb/submit). Isian per komponen mengikuti tipenya. */
/** `payslips` = bagian slip gaji (daftar + unggah, dibuat di server page), tampil sebelum tombol kirim karena ikut syarat kirim. */
/** `candidate` = nama dan tanggal lahir dari profil (GET /portal): hanya tampil, tidak ikut disimpan. */
export function CnbForm({
  cnb,
  candidate,
  components,
  ptkp,
  editable,
  freshGraduate,
  payslips,
}: {
  cnb: PortalCnb;
  candidate: { nama: string; tanggal_lahir: string | null };
  components: CnbComponentDef[];
  ptkp: Ref[];
  editable: boolean;
  /** Fresh graduate: penghasilan saat ini dan slip gaji tidak wajib. */
  freshGraduate: boolean;
  payslips?: ReactNode;
}) {
  const { t, f } = useI18n();
  const o = t.portal.offering;
  const router = useRouter();
  const [header, setHeader] = useState<Record<string, string>>(() => Object.fromEntries(HEADER.map((k) => [k, str(cnb[k])])));
  // satu isian per komponen, sisi, dan nomor baris (urutan; hanya Tunjangan Lainnya yang bisa lebih dari 1 baris)
  const [cells, setCells] = useState<Record<string, Cell>>(() =>
    Object.fromEntries(
      cnb.items.map((i) => {
        const cell: Cell = { basis: i.basis ?? "", jumlah: str(i.jumlah), ya_tidak: str(i.ya_tidak), hari: str(i.hari), keterangan: i.keterangan ?? "", tenor_tahun: str(i.tenor_tahun), nama: i.nama ?? "" };
        // nama baris "lainnya" dari template ada di nama_komponen: taruh di kolom nama yang dipakai form
        const def = components.find((c) => c.kode === i.kode_komponen);
        const field = def ? nameField(def) : null;
        if (field && i.nama_komponen) cell[field] = i.nama_komponen;
        return [`${i.kode_komponen}|${i.sisi}|${i.urutan ?? 1}`, cell];
      }),
    ),
  );
  // jumlah baris yang tampil per komponen: sebanyak urutan tersimpan, minimal 1
  const [lineCount, setLineCount] = useState<Record<string, number>>(() => {
    const counts: Record<string, number> = {};
    for (const i of cnb.items) counts[i.kode_komponen] = Math.max(counts[i.kode_komponen] ?? 1, i.urutan ?? 1);
    return counts;
  });
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<string>();
  const [missing, setMissing] = useState<string[]>([]);
  const [confirming, setConfirming] = useState(false);
  const [pending, start] = useTransition();
  // section sesuai urutan baris (dari template, atau A/C/D pada daftar lama)
  const sections = useMemo(() => {
    const order = [...new Set(components.map((c) => c.seksi))];
    return order.map((seksi) => {
      const rows = components.filter((c) => c.seksi === seksi);
      const judul = rows[0]?.seksi_judul;
      // huruf section (A/C/D) untuk teks petunjuknya; judul template "A. Penghasilan ..." diawali huruf itu
      const letter = judul ? judul.trim().charAt(0).toUpperCase() : seksi;
      return { seksi, rows, title: judul ?? o.sections[seksi] ?? seksi, hint: o.sectionHints[letter] };
    });
  }, [components, o]);

  /** Nett/gross yang dicetak form Excel bisnis untuk baris ini; hanya saran, kandidat boleh mengubahnya. */
  // baris yang namanya diisi kandidat sendiri tidak diberi saran: kandidat harus memilih nett/gross sendiri
  const defaultBasis = (kode: string, side: Side, n: number) => {
    const c = components.find((x) => x.kode === kode);
    return c && !nameField(c) ? (c.basis_default?.[n - 1]?.[side] ?? "") : "";
  };
  const cell = (kode: string, side: Side, n = 1): Cell => cells[`${kode}|${side}|${n}`] ?? { ...EMPTY, basis: defaultBasis(kode, side, n) };
  const setCell = (kode: string, side: Side, n: number, patch: Partial<Cell>) => {
    setSaved(false);
    setCells((cur) => ({ ...cur, [`${kode}|${side}|${n}`]: { ...cell(kode, side, n), ...patch } }));
  };
  const linesOf = (c: CnbComponentDef) => Math.min(lineCount[c.kode] ?? 1, c.maks_baris ?? 1);
  const addLine = (c: CnbComponentDef) => (setSaved(false), setLineCount((cur) => ({ ...cur, [c.kode]: linesOf(c) + 1 })));
  /** Baris ke-`at` dihapus; baris sesudahnya naik satu nomor. Isian yang dibuang tidak ikut terkirim (simpan mengganti semua baris). */
  const removeLine = (c: CnbComponentDef, at: number) => {
    const n = linesOf(c);
    setSaved(false);
    setCells((cur) => {
      const next = { ...cur };
      for (const side of SIDES) {
        for (let i = at; i < n; i++) {
          const below = next[`${c.kode}|${side}|${i + 1}`];
          if (below) next[`${c.kode}|${side}|${i}`] = below;
          else delete next[`${c.kode}|${side}|${i}`];
        }
        delete next[`${c.kode}|${side}|${n}`];
      }
      return next;
    });
    setLineCount((cur) => ({ ...cur, [c.kode]: n - 1 }));
  };
  /**
   * Kolom yang menyimpan nama baris yang diisi kandidat sendiri, satu nama untuk kedua sisi: `keterangan` pada tunjangan nominal
   * (Tunjangan Lainnya, Tunjangan Tahunan Lainnya), `nama` pada Benefit Lainnya (keterangan-nya isi teks tiap sisi). null = baris biasa.
   */
  function nameField(c: CnbComponentDef): "keterangan" | "nama" | null {
    return c.kolom.includes("nama") ? "nama" : c.kolom.includes("keterangan") && c.kolom.includes("basis") ? "keterangan" : null;
  }
  const lineName = (c: CnbComponentDef, n: number) => {
    const field = nameField(c);
    return field ? cell(c.kode, "expected", n)[field] || cell(c.kode, "current", n)[field] : "";
  };
  const setLineName = (c: CnbComponentDef, n: number, name: string) => {
    const field = nameField(c);
    if (!field) return;
    setSaved(false);
    setCells((cur) => {
      const next = { ...cur };
      for (const side of SIDES) next[`${c.kode}|${side}|${n}`] = { ...(cur[`${c.kode}|${side}|${n}`] ?? cell(c.kode, side, n)), [field]: name };
      return next;
    });
  };

  /**
   * Hanya baris yang diisi yang dikirim; kolom yang tidak dipakai tipe komponennya tidak ikut. Nett/gross saja (saran bawaan)
   * tidak dianggap isian, supaya baris kosong tidak tersimpan.
   */
  const payload = () => {
    const items: CnbItem[] = [];
    for (const c of components) {
      for (let n = 1; n <= linesOf(c); n++) {
        for (const side of SIDES) {
          const v = cell(c.kode, side, n);
          const line: CnbItem = { kode_komponen: c.kode, sisi: side };
          if (n > 1) line.urutan = n;
          let filled = false;
          if (c.kolom.includes("jumlah") && v.jumlah !== "") {
            line.jumlah = num(v.jumlah);
            filled = true;
          }
          if (c.kolom.includes("ya_tidak") && v.ya_tidak !== "") {
            line.ya_tidak = v.ya_tidak === "1";
            filled = true;
          }
          if (c.kolom.includes("hari") && v.hari !== "") {
            line.hari = Number(v.hari);
            filled = true;
          }
          if (c.kolom.includes("tenor_tahun") && v.tenor_tahun !== "") {
            line.tenor_tahun = Number(v.tenor_tahun);
            filled = true;
          }
          if (c.kolom.includes("keterangan") && v.keterangan.trim() !== "") {
            line.keterangan = v.keterangan.trim();
            filled = true;
          }
          if (c.kolom.includes("nama") && v.nama.trim() !== "") {
            line.nama = v.nama.trim();
            filled = true;
          }
          if (!filled) continue;
          if (c.kolom.includes("basis") && v.basis !== "") line.basis = v.basis as "nett" | "gross";
          items.push(line);
        }
      }
    }
    return {
      kode_tipe_ptkp: header.kode_tipe_ptkp || null,
      posisi_saat_ini: header.posisi_saat_ini.trim() || null,
      perusahaan_saat_ini: header.perusahaan_saat_ini.trim() || null,
      thp_saat_ini: num(header.thp_saat_ini),
      thp_diharapkan: num(header.thp_diharapkan),
      items,
    };
  };

  /**
   * Baris yang diisi kandidat sendiri (tunjangan/benefit lainnya) baru boleh disimpan bila lengkap: ada namanya, dan setiap nominalnya
   * sudah dipilih nett/gross. Baris yang sama sekali kosong diabaikan.
   */
  const lineProblems = (c: CnbComponentDef, n: number) => {
    const field = nameField(c);
    if (!field) return { name: false, basis: [] as Side[] };
    const sides = SIDES.map((side) => cell(c.kode, side, n));
    const used = sides.some((v) => v.jumlah !== "" || (field === "nama" && v.keterangan.trim() !== ""));
    return {
      name: used && lineName(c, n).trim() === "",
      basis: SIDES.filter((side, i) => c.kolom.includes("basis") && sides[i].jumlah !== "" && sides[i].basis === ""),
    };
  };
  const [checked, setChecked] = useState(false);
  const validate = () => {
    const problems = components.flatMap((c) => Array.from({ length: linesOf(c) }, (_, i) => lineProblems(c, i + 1)));
    const messages = [
      problems.some((p) => p.name) && o.lineNameRequired,
      problems.some((p) => p.basis.length > 0) && o.lineBasisRequired,
    ].filter((m): m is string => Boolean(m));
    return messages;
  };

  const save = (then?: () => Promise<void>) =>
    start(async () => {
      setError(undefined);
      setMissing([]);
      setChecked(true);
      const problems = validate();
      if (problems.length > 0) {
        setError(problems.join(" "));
        return;
      }
      const res = await saveCnbAction(payload());
      if (!res?.ok) {
        setError(res?.error);
        return;
      }
      setSaved(true);
      if (then) await then();
      router.refresh();
    });

  const submit = () =>
    save(async () => {
      const res = await submitCnbAction();
      if (!res?.ok) {
        setError(res?.missing?.length ? o.missing : res?.error);
        setMissing(res?.missing ?? []);
      }
    });

  const missingLabel = (key: string) => {
    if (o.missingLabels[key]) return o.missingLabels[key];
    const [kode, side, ...rest] = key.split(".");
    if (rest.length > 0) return o.basisRequired;
    return o.missingComponent(side === "current" ? o.current : o.expected, components.find((c) => c.kode === kode)?.label ?? o.component[kode] ?? kode);
  };

  // slip yang sudah diunggah sesudah kirim gagal tidak lagi ditampilkan sebagai kekurangan
  const uploaded = new Set<number | null>(cnb.payslips.map((p) => p.urutan));
  const shownMissing = missing.filter((k) => !(k === "payslip_1" && uploaded.has(1)) && !(k === "payslip_2" && uploaded.has(2)) && !(k === "payslip" && uploaded.has(1) && uploaded.has(2)));

  const money = (v: string) => (v ? f.money(Number(v)) : "-");

  // nama dan tanggal lahir: dari data lamaran, tidak bisa diubah di sini
  const fromProfile = (k: "nama" | "tanggal_lahir", value: string) => (
    <Field label={o.fields[k]} htmlFor={`cnb-${k}`} hint={o.fromProfile}>
      <Input id={`cnb-${k}`} value={value} readOnly disabled />
    </Field>
  );

  const textField = (k: "posisi_saat_ini" | "perusahaan_saat_ini" | "thp_saat_ini" | "thp_diharapkan") => (
    <Field label={o.fields[k]} required={k === "thp_diharapkan" || (k === "thp_saat_ini" && !freshGraduate)} htmlFor={`cnb-${k}`}>
      {k.startsWith("thp") ? (
        <MoneyInput id={`cnb-${k}`} placeholder="0" value={header[k]} onValueChange={(v) => (setSaved(false), setHeader((h) => ({ ...h, [k]: v })))} />
      ) : (
        <Input id={`cnb-${k}`} maxLength={150} value={header[k]} onChange={(e) => (setSaved(false), setHeader((h) => ({ ...h, [k]: e.target.value })))} />
      )}
    </Field>
  );

  return (
    <div className="space-y-6">
      {editable ? (
        <div className="grid gap-5 sm:grid-cols-2">
          {fromProfile("nama", candidate.nama)}
          {textField("posisi_saat_ini")}
          {textField("perusahaan_saat_ini")}
          {fromProfile("tanggal_lahir", candidate.tanggal_lahir ? f.date(candidate.tanggal_lahir) : "")}
          <Field label={o.fields.kode_tipe_ptkp} required htmlFor="cnb-ptkp">
              <Select id="cnb-ptkp" value={header.kode_tipe_ptkp} onChange={(e) => (setSaved(false), setHeader((h) => ({ ...h, kode_tipe_ptkp: e.target.value })))}>
                <option value="">{t.portal.form.choose}</option>
                {ptkp.map((r) => (
                  <option key={r.kode} value={r.kode}>
                    {r.nama}
                  </option>
                ))}
              </Select>
          </Field>
          {textField("thp_saat_ini")}
          {textField("thp_diharapkan")}
        </div>
      ) : (
        <DataList
          items={[
            { key: "nama", label: o.fields.nama, value: candidate.nama || "-" },
            { key: "posisi", label: o.fields.posisi_saat_ini, value: header.posisi_saat_ini || "-" },
            { key: "perusahaan", label: o.fields.perusahaan_saat_ini, value: header.perusahaan_saat_ini || "-" },
            { key: "lahir", label: o.fields.tanggal_lahir, value: candidate.tanggal_lahir ? f.date(candidate.tanggal_lahir) : "-" },
            { key: "ptkp", label: o.fields.kode_tipe_ptkp, value: ptkp.find((r) => r.kode === header.kode_tipe_ptkp)?.nama ?? "-" },
            { key: "thp", label: o.fields.thp_saat_ini, value: money(header.thp_saat_ini) },
            { key: "harap", label: o.fields.thp_diharapkan, value: money(header.thp_diharapkan) },
          ]}
        />
      )}

      {sections.map(({ seksi, rows, title, hint }) => (
        <section key={seksi}>
          <h3 className="text-[13px] font-semibold tracking-[0.12em] text-heading uppercase">{title}</h3>
          {editable && hint && <p className="mt-1 mb-2.5 text-[13px] text-muted">{hint}</p>}
          <div className={cn("overflow-x-auto rounded-md border border-line bg-white", !editable && "mt-2.5")}>
            <table className={cn("w-full table-fixed text-sm", editable ? "min-w-[860px]" : "min-w-[560px]")}>
              <thead className="border-b border-line bg-surface text-left text-[13px] text-heading">
                <tr>
                  <th scope="col" className="w-[34%] px-4 py-3 font-bold">{o.componentHead}</th>
                  <th scope="col" className="border-l border-line px-4 py-3 font-bold">{o.current}</th>
                  <th scope="col" className="border-l border-line px-4 py-3 font-bold">{o.expected}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {rows.flatMap((c) => {
                  const field = nameField(c);
                  const named = field !== null;
                  const isBenefit = field === "nama";
                  const lines = Array.from({ length: linesOf(c) }, (_, i) => i + 1).map((n) => {
                    const multi = (c.maks_baris ?? 1) > 1;
                    const label = c.label ?? o.component[c.kode] ?? c.kode;
                    const name = named ? lineName(c, n) || `${label} ${n}` : multi ? `${label} ${n}` : label;
                    return (
                      <tr key={`${c.kode}-${n}`} className="align-top">
                        <th scope="row" className={cn("px-4 text-left font-medium text-heading", !editable ? "py-2.5" : named ? "py-2" : "py-4")}>
                          {named && editable ? (
                            <div className="flex items-center gap-1.5">
                              <Input
                                aria-label={`${label} ${n}: ${isBenefit ? o.benefitName : o.allowanceName}`}
                                placeholder={isBenefit ? o.benefitNamePlaceholder : o.allowanceNamePlaceholder}
                                maxLength={isBenefit ? 150 : 1000}
                                value={lineName(c, n)}
                                onChange={(e) => setLineName(c, n, e.target.value)}
                                aria-invalid={checked && lineProblems(c, n).name}
                                className="h-9 font-normal"
                              />
                              {linesOf(c) > 1 && (
                                <button
                                  type="button"
                                  onClick={() => removeLine(c, n)}
                                  aria-label={`${o.removeLine}: ${name}`}
                                  title={o.removeLine}
                                  className="grid size-9 shrink-0 place-items-center rounded-md text-muted hover:bg-danger-soft hover:text-danger-dark"
                                >
                                  <Trash2 aria-hidden className="size-4" />
                                </button>
                              )}
                            </div>
                          ) : (
                            name
                          )}
                        </th>
                        {SIDES.map((side) => (
                          <td key={side} className={cn("border-l border-line px-4", editable ? "py-2" : "py-2.5")}>
                            <CellInput def={c} name={name} value={cell(c.kode, side, n)} onChange={(p) => setCell(c.kode, side, n, p)} editable={editable} id={`${c.kode}-${n}-${side}`} hideText={field === "keterangan"} basisInvalid={checked && lineProblems(c, n).basis.includes(side)} />
                          </td>
                        ))}
                      </tr>
                    );
                  });
                  if (editable && named && linesOf(c) < (c.maks_baris ?? 1)) {
                    lines.push(
                      <tr key={`${c.kode}-add`}>
                        <td colSpan={3} className="px-4 py-2">
                          <button type="button" onClick={() => addLine(c)} className="inline-flex items-center gap-1.5 rounded-md px-1 py-1 text-[13px] font-medium text-teal-900 hover:underline">
                            <Plus aria-hidden className="size-4" /> {isBenefit ? o.addBenefit : o.addAllowance}
                          </button>
                        </td>
                      </tr>,
                    );
                  }
                  return lines;
                })}
              </tbody>
            </table>
          </div>
        </section>
      ))}

      {payslips && (
        <section>
          <h3 className="text-[13px] font-semibold tracking-[0.12em] text-heading uppercase">{o.payslips}</h3>
          {editable && <p className="mt-1 mb-2.5 text-[13px] text-muted">{o.payslipsHint}</p>}
          <div className={cn("space-y-4 text-sm", !editable && "mt-2")}>{payslips}</div>
        </section>
      )}

      {editable && (
        <div className="space-y-3">
          <FormError message={missing.length > 0 && shownMissing.length === 0 ? undefined : error} />
          {shownMissing.length > 0 && (
            <ul className="list-disc space-y-0.5 pl-5 text-sm text-danger-dark">
              {[...new Set(shownMissing.map(missingLabel))].map((m) => (
                <li key={m}>{m}</li>
              ))}
            </ul>
          )}
          <div className="flex flex-wrap items-center gap-3">
            <Button type="button" onClick={() => save()} disabled={pending}>
              {pending && <Loader2 aria-hidden className="size-4 animate-spin" />}
              {o.save}
            </Button>
            <Button type="button" variant="accent" onClick={() => setConfirming(true)} disabled={pending}>
              {o.submit}
            </Button>
            {saved && !pending && (
              <span role="status" className="text-sm text-ok-dark">
                {o.saved}
              </span>
            )}
          </div>
          <ConfirmDialog
            open={confirming}
            message={o.submitConfirm}
            confirmLabel={o.submit}
            cancelLabel={t.portal.form.cancel}
            onCancel={() => setConfirming(false)}
            onConfirm={() => {
              setConfirming(false);
              submit();
            }}
          />
        </div>
      )}
    </div>
  );
}

function CellInput({ def, name, value, onChange, editable, id, hideText, basisInvalid }: { def: CnbComponentDef; name: string; value: Cell; onChange: (p: Partial<Cell>) => void; editable: boolean; id: string; hideText?: boolean; basisInvalid?: boolean }) {
  const { t, f } = useI18n();
  const o = t.portal.offering;
  const hasText = def.kolom.includes("keterangan") && !hideText;

  if (!editable) {
    const parts = [
      value.jumlah && `${f.money(Number(value.jumlah))}${value.basis ? ` (${o.basis[value.basis]})` : ""}`,
      value.ya_tidak && (value.ya_tidak === "1" ? t.portal.form.yes : t.portal.form.no),
      value.hari && `${value.hari} ${o.days}`,
      value.tenor_tahun && `${value.tenor_tahun} ${o.years}`,
      !hideText && value.keterangan,
    ].filter(Boolean);
    return <span className={cn("whitespace-pre-line", parts.length > 0 ? "text-heading" : "text-subtle")}>{parts.join(" · ") || "-"}</span>;
  }

  if (def.tipe === "ya_tidak") {
    return (
      <div className="space-y-1.5">
        <Select id={id} aria-label={name} value={value.ya_tidak} onChange={(e) => onChange({ ya_tidak: e.target.value })} className="h-9">
          <option value="">-</option>
          <option value="1">{t.portal.form.yes}</option>
          <option value="0">{t.portal.form.no}</option>
        </Select>
        {/* Kendaraan Operasional: jenis kendaraan / plafon */}
        {hasText && <Input aria-label={`${name}: ${o.vehicleType}`} placeholder={o.vehicleType} maxLength={1000} value={value.keterangan} onChange={(e) => onChange({ keterangan: e.target.value })} className="h-9" />}
        {/* Car Ownership Program: plafon dan tenor */}
        {def.kolom.includes("jumlah") && <MoneyInput aria-label={`${name}: ${o.plafon}`} placeholder={o.plafon} value={value.jumlah} onValueChange={(v) => onChange({ jumlah: v })} compact className="w-full" />}
        {def.kolom.includes("tenor_tahun") && (
          <div className="flex items-center gap-2">
            <Input aria-label={`${name}: ${o.tenor}`} placeholder={o.tenor} inputMode="numeric" maxLength={2} value={value.tenor_tahun} onChange={(e) => onChange({ tenor_tahun: e.target.value.replace(/\D/g, "") })} className="h-9 w-20" />
            <span className="text-muted">{o.years}</span>
          </div>
        )}
      </div>
    );
  }
  if (def.tipe === "hari") {
    return (
      <div className="flex items-center gap-2">
        <Input id={id} aria-label={name} inputMode="numeric" maxLength={3} value={value.hari} onChange={(e) => onChange({ hari: e.target.value.replace(/\D/g, "") })} className="h-9 w-20" />
        <span className="text-muted">{o.days}</span>
      </div>
    );
  }
  if (def.tipe === "teks") {
    return <Textarea id={id} aria-label={name} placeholder={def.kolom.includes("nama") ? o.benefitTextPlaceholder : undefined} value={value.keterangan} maxLength={1000} onChange={(e) => onChange({ keterangan: e.target.value })} className="min-h-16" />;
  }
  return (
    <div className="space-y-1.5">
      <div className="flex gap-1.5">
        {/* lebar dikunci di wrapper: `control` bawaan Select sudah w-full dan cn() tidak menyelesaikan bentrokan class */}
        <div className="w-[116px] shrink-0">
          <Select aria-label={`${name}: nett/gross`} value={value.basis} onChange={(e) => onChange({ basis: e.target.value })} aria-invalid={basisInvalid || undefined} className={cn("h-9", !value.basis && value.jumlah && "border-danger")}>
            <option value="">-</option>
            <option value="nett">{o.basis.nett}</option>
            <option value="gross">{o.basis.gross}</option>
          </Select>
        </div>
        <MoneyInput id={id} aria-label={name} placeholder="0" value={value.jumlah} onValueChange={(v) => onChange({ jumlah: v })} compact className="min-w-0 flex-1" />
      </div>
      {hasText && <Input aria-label={`${name}: ${o.otherDescription}`} placeholder={o.otherDescription} maxLength={1000} value={value.keterangan} onChange={(e) => onChange({ keterangan: e.target.value })} className="h-9" />}
    </div>
  );
}

export function DeletePayslipButton({ id, label }: { id: number; label: string }) {
  const router = useRouter();
  const [pending, start] = useTransition();
  return (
    <Button
      type="button"
      variant="ghost"
      size="sm"
      aria-label={label}
      disabled={pending}
      onClick={() =>
        start(async () => {
          await deletePayslipAction(id);
          router.refresh();
        })
      }
    >
      {pending ? <Loader2 aria-hidden className="size-4 animate-spin" /> : <Trash2 aria-hidden className="size-4" />}
    </Button>
  );
}
