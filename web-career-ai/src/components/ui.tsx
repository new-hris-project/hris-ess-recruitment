import Link from "next/link";
import type { ComponentProps, ReactNode } from "react";
import { ArrowLeft } from "lucide-react";
import { cn } from "@/lib/format";
import { control } from "./control";
import { FieldError } from "./field-error";

/*
 * Komponen dasar yang dipakai ulang di seluruh situs (padanan global widget di web-hris).
 * Warna & ukuran memakai token dari src/app/globals.css — jangan menulis ulang kelasnya di halaman.
 */

type Variant = "primary" | "accent" | "outline" | "ghost" | "danger";
type Size = "sm" | "md" | "lg";

const base =
  "inline-flex items-center justify-center gap-2 font-semibold whitespace-nowrap rounded-md transition-colors disabled:opacity-50 disabled:pointer-events-none";
const variants: Record<Variant, string> = {
  primary: "bg-teal-900 text-white hover:bg-teal-800",
  accent: "bg-palm-700 text-white hover:bg-palm-600",
  outline: "border border-line-strong bg-white text-heading hover:border-teal-700 hover:text-teal-900",
  ghost: "text-secondary hover:bg-surface-muted hover:text-heading",
  danger: "border border-danger-line bg-white text-danger-dark hover:bg-danger-soft",
};
const sizes: Record<Size, string> = {
  sm: "h-8 px-3 text-[13px]",
  md: "h-10 px-4 text-sm",
  lg: "h-12 px-6 text-[15px]",
};

export function buttonClass(variant: Variant = "primary", size: Size = "md", extra?: string) {
  return cn(base, variants[variant], sizes[size], extra);
}

export function Button({
  variant,
  size,
  className,
  ...props
}: ComponentProps<"button"> & { variant?: Variant; size?: Size }) {
  return <button className={buttonClass(variant, size, className)} {...props} />;
}

export function LinkButton({
  variant,
  size,
  className,
  ...props
}: ComponentProps<typeof Link> & { variant?: Variant; size?: Size }) {
  return <Link className={buttonClass(variant, size, className)} {...props} />;
}

export { Field } from "./field";
export { FieldError } from "./field-error";
export { Select } from "./select";

export function Input({ className, ...props }: ComponentProps<"input">) {
  return <input className={cn(control, !/(^|\s)h-/.test(className ?? "") && "h-10", className)} {...props} />;
}

/** Angka → teks dengan titik ribuan ("1000000" → "1.000.000"). */
export const groupDigits = (digits: string) => digits.replace(/\B(?=(\d{3})+(?!\d))/g, ".");

/**
 * Isian uang: "Rp" di depan dan titik ribuan saat diketik (1.000.000), nilainya tetap angka polos ("1000000"), jadi
 * tempat lain cukup mengirim `value` apa adanya. Posisi kursor dijaga dari kanan supaya tidak melompat saat titik bertambah.
 */
export function MoneyInput({
  value,
  onValueChange,
  compact,
  className,
  ...props
}: Omit<ComponentProps<"input">, "value" | "onChange" | "type" | "size"> & {
  value: string;
  onValueChange: (digits: string) => void;
  /** tinggi 36 (baris tabel C&B) alih-alih 40 */
  compact?: boolean;
}) {
  return (
    <div className={cn("relative", className)}>
      <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-[14px] font-medium text-muted">Rp</span>
      <input
        {...props}
        type="text"
        inputMode="numeric"
        autoComplete="off"
        // nilai dari API bisa berdesimal ("9000000.00"): rupiah ditampilkan tanpa sen
        value={groupDigits(value.split(".")[0].replace(/\D/g, ""))}
        onChange={(e) => {
          const el = e.target;
          // jumlah karakter di kanan kursor, dipakai lagi setelah titik ribuan disusun ulang
          const fromEnd = el.value.length - (el.selectionStart ?? el.value.length);
          const digits = el.value.replace(/\D/g, "").replace(/^0+(?=\d)/, "").slice(0, 15);
          onValueChange(digits);
          requestAnimationFrame(() => {
            const pos = Math.max(0, groupDigits(digits).length - fromEnd);
            el.setSelectionRange(pos, pos);
          });
        }}
        className={cn(control, compact ? "h-9" : "h-10", "pl-10 tabular-nums")}
      />
    </div>
  );
}

export function Textarea({ className, ...props }: ComponentProps<"textarea">) {
  return <textarea className={cn(control, "min-h-24 py-2.5 leading-relaxed", className)} {...props} />;
}

type Tone = "neutral" | "teal" | "palm" | "ok" | "warn" | "danger" | "info";
const tones: Record<Tone, string> = {
  neutral: "bg-surface-muted text-secondary border-line",
  teal: "bg-teal-50 text-teal-900 border-teal-100",
  palm: "bg-palm-50 text-palm-700 border-palm-100",
  ok: "bg-ok-soft text-ok-dark border-ok-line",
  warn: "bg-warn-soft text-warn-dark border-warn-line",
  danger: "bg-danger-soft text-danger-dark border-danger-line",
  info: "bg-info-soft text-info-dark border-info-line",
};

export function Badge({ tone = "neutral", children, className }: { tone?: Tone; children: ReactNode; className?: string }) {
  return (
    <span
      className={cn(
        "inline-flex items-center gap-1 rounded-sm border px-1.5 py-0.5 text-[11.5px] font-semibold leading-none",
        tones[tone],
        className,
      )}
    >
      {children}
    </span>
  );
}

export function Panel({ className, ...props }: ComponentProps<"section">) {
  return <section className={cn("rounded-lg border border-line bg-white", className)} {...props} />;
}

/** `hint`: kalimat penjelas di bawah judul; `eyebrow`: penanda singkat di atas judul. */
export function PanelHeader({ title, action, eyebrow, hint }: { title: string; action?: ReactNode; eyebrow?: string; hint?: string }) {
  return (
    <header className={cn("flex justify-between gap-4 border-b border-line-soft px-5 py-4", hint ? "items-center" : "items-end")}>
      <div>
        {eyebrow && <p className="eyebrow mb-1">{eyebrow}</p>}
        <h2 className="text-[15px] font-semibold">{title}</h2>
        {hint && <p className="mt-0.5 text-[13px] text-muted">{hint}</p>}
      </div>
      {action}
    </header>
  );
}

/** `head`: kepala satu entri daftar (mis. nama anggota keluarga): satu baris penuh dengan latar tipis. */
export type DataItem = { key: string; label: string; value: ReactNode; wide?: boolean; head?: boolean };

/** Dua kolom: data yang sendirian di barisnya memakai baris penuh, supaya tidak ada kotak kosong di sebelahnya. */
function fillRows(items: DataItem[]): DataItem[] {
  const out: DataItem[] = [];
  let left = true;
  for (const [i, item] of items.entries()) {
    const wide: boolean = item.wide || (left && (i === items.length - 1 || !!items[i + 1].wide));
    out.push({ ...item, wide });
    left = wide || !left;
  }
  return out;
}

/** Data yang hanya dibaca: tiap data punya kotaknya sendiri (label di atas, isi di bawah) dengan garis pembatas. */
export function DataList({ items, columns = 2 }: { items: DataItem[]; columns?: 2 | 3 }) {
  const cells = columns === 2 ? fillRows(items) : items;
  return (
    <dl className={cn("grid overflow-hidden rounded-md border border-line bg-white text-sm", columns === 3 ? "sm:grid-cols-3" : "sm:grid-cols-2")}>
      {cells.map(({ key, label, value, wide, head }) => (
        <div key={key} className={cn("-mt-px -ml-px border-t border-l border-line px-4 py-3", wide && "sm:col-span-full", head && "bg-surface")}>
          <dt className="text-[12.5px] text-muted">{label}</dt>
          <dd className="mt-1 font-semibold break-words whitespace-pre-line text-heading">{value}</dd>
        </div>
      ))}
    </dl>
  );
}

export function EmptyState({ title, body, action }: { title: string; body: string; action?: ReactNode }) {
  return (
    <div className="flex flex-col items-start gap-3 px-5 py-10">
      <p className="font-serif text-xl text-heading">{title}</p>
      <p className="max-w-md text-sm text-muted">{body}</p>
      {action}
    </div>
  );
}

/** Judul halaman: eyebrow (opsional), judul serif, dan deskripsi (opsional). */
export function PageHeader({
  eyebrow,
  title,
  description,
  size = "md",
  className,
  children,
}: {
  eyebrow?: ReactNode;
  title: ReactNode;
  description?: ReactNode;
  size?: "md" | "lg";
  className?: string;
  children?: ReactNode;
}) {
  return (
    <header className={className}>
      {eyebrow && <p className="eyebrow mb-1.5 text-palm-700">{eyebrow}</p>}
      <h1 className={cn("font-serif leading-tight font-semibold", size === "lg" ? "text-4xl" : "text-3xl")}>{title}</h1>
      {description && <div className="mt-1.5 text-secondary">{description}</div>}
      {children}
    </header>
  );
}

/** Link "kembali" dengan ikon panah di atas halaman. */
export function BackLink({ href, onClick, children }: { href: string; onClick?: ComponentProps<typeof Link>["onClick"]; children: ReactNode }) {
  return (
    <Link href={href} onClick={onClick} className="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-teal-900">
      <ArrowLeft aria-hidden className="size-4" /> {children}
    </Link>
  );
}

/**
 * Checkbox berbingkai dengan teks penjelasan (persetujuan data, fresh graduate, pernyataan).
 * Props lain diteruskan ke <input>, jadi bisa dipakai dengan `register()` react-hook-form.
 */
export function CheckboxCard({
  children,
  error,
  className,
  ...props
}: Omit<ComponentProps<"input">, "type" | "children"> & { children: ReactNode; error?: string }) {
  // Pesan error dihubungkan ke checkbox supaya ikut dibacakan pembaca layar.
  const errorId = error && (props.id ?? props.name) ? `${props.id ?? props.name}-error` : undefined;
  return (
    <div className={className}>
      <label
        className={cn(
          "flex items-start gap-3 rounded-md border bg-surface p-4 text-sm leading-relaxed text-body",
          error ? "border-danger" : "border-line",
          props.disabled && "opacity-70",
        )}
      >
        <input type="checkbox" className="mt-0.5 size-4 shrink-0 accent-teal-900" aria-invalid={error ? true : undefined} aria-describedby={errorId} {...props} />
        <span>{children}</span>
      </label>
      <FieldError id={errorId} message={error} className="mt-1.5" />
    </div>
  );
}
