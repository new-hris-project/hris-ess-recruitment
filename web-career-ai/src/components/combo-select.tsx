"use client";

import { useId, useMemo, useRef, useState } from "react";
import { ChevronDown } from "lucide-react";
import { Input } from "@/components/ui";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";

type Option = { kode: string; nama: string };

/** Huruf kecil tanpa tanda aksen, untuk mencocokkan ketikan dengan nama pilihan. */
const fold = (s: string) =>
  s
    .normalize("NFD")
    .replace(/[̀-ͯ]/g, "")
    .toLowerCase()
    .trim();

/**
 * Dropdown yang bisa dicari, untuk daftar yang sudah dimuat tapi panjang (jurusan, provinsi, bank, negara). Saat dibuka
 * tampil [limit] pilihan pertama; ketikan menyaring nama yang mengandung kata itu (di mana saja, bukan hanya di awal).
 * Nilainya kode pilihan: keluar dari isian dengan teks yang tidak dipilih mengembalikan pilihan sebelumnya, kecuali
 * teks itu cocok dengan tepat satu pilihan (langsung dipilih) atau dikosongkan (pilihan dihapus).
 * Dengan [onOther]: baris terakhir "Pakai “…”" menyimpan teks yang diketik sebagai "Lainnya" ([other]), kodenya kosong.
 * [name] mengisi input tersembunyi supaya ikut terkirim di form biasa (FormData).
 */
export function ComboSelect({
  id,
  name,
  options,
  value,
  onChange,
  invalid,
  disabled,
  other,
  onOther,
  limit = 50,
}: {
  id: string;
  name?: string;
  options: Option[];
  value: string;
  onChange: (v: string) => void;
  invalid?: boolean;
  disabled?: boolean;
  other?: string;
  onOther?: (text: string) => void;
  limit?: number;
}) {
  const { t } = useI18n();
  const c = t.common;
  const listId = `${useId()}-list`;
  const selected = value ? (options.find((o) => o.kode === value)?.nama ?? value) : (other ?? "");
  const [query, setQuery] = useState<string | null>(null); // null = tidak sedang mengetik, isian menampilkan pilihan
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const listRef = useRef<HTMLUListElement>(null);
  const text = query ?? selected;

  const matches = useMemo(() => {
    const q = fold(query ?? "");
    return q ? options.filter((o) => fold(o.nama).includes(q)) : options;
  }, [options, query]);
  const shown = matches.slice(0, limit);
  const typed = (query ?? "").trim();
  const canOther = !!onOther && typed !== "" && !options.some((o) => fold(o.nama) === fold(typed));
  const rows = shown.length + (canOther ? 1 : 0);

  const close = () => {
    setOpen(false);
    setQuery(null);
  };
  const pick = (o: Option) => {
    onChange(o.kode);
    if (other) onOther?.("");
    close();
  };
  const keepTyped = () => {
    onChange("");
    onOther?.(typed);
    close();
  };
  const leave = () => {
    if (query === null) return setOpen(false);
    if (!typed) {
      if (value) onChange("");
      if (other) onOther?.("");
      return close();
    }
    const exact = matches.filter((o) => fold(o.nama) === fold(typed));
    const only = exact.length === 1 ? exact[0] : matches.length === 1 ? matches[0] : undefined;
    if (only) pick(only);
    else close();
  };
  const move = (to: number) => {
    const next = (to + rows) % rows;
    setActive(next);
    listRef.current?.children[next]?.scrollIntoView({ block: "nearest" });
  };

  return (
    <div className="relative">
      {name && <input type="hidden" name={name} value={value} />}
      <Input
        id={id}
        role="combobox"
        aria-expanded={open}
        aria-controls={listId}
        aria-autocomplete="list"
        aria-activedescendant={open && rows ? `${listId}-${active}` : undefined}
        aria-invalid={invalid || undefined}
        autoComplete="off"
        disabled={disabled}
        className="pr-9"
        value={text}
        placeholder={open ? c.typeToSearch : c.choose}
        onFocus={(e) => {
          e.target.select();
          setActive(0);
          setOpen(true);
        }}
        onClick={() => setOpen(true)}
        onBlur={() => setTimeout(leave, 150)}
        onChange={(e) => {
          setQuery(e.target.value);
          setActive(0);
          setOpen(true);
        }}
        onKeyDown={(e) => {
          if (e.key === "ArrowDown" || e.key === "ArrowUp") {
            e.preventDefault();
            if (!open) return setOpen(true);
            if (rows) move(active + (e.key === "ArrowDown" ? 1 : -1));
          } else if (e.key === "Enter" && open) {
            e.preventDefault();
            if (active < shown.length) pick(shown[active]);
            else if (canOther) keepTyped();
          } else if (e.key === "Escape" && open) {
            e.preventDefault();
            close();
          }
        }}
      />
      <ChevronDown aria-hidden className="pointer-events-none absolute right-3 top-3 size-4 text-muted" />
      {other && !value && !open && <p className="mt-1 text-[12.5px] text-muted">{t.portal.form.otherNote}</p>}
      {open && (
        <ul
          ref={listRef}
          id={listId}
          role="listbox"
          className="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-md border border-line bg-white py-1 text-sm shadow-lg"
        >
          {shown.map((o, i) => (
            <li
              key={o.kode}
              id={`${listId}-${i}`}
              role="option"
              aria-selected={o.kode === value}
              onMouseDown={(e) => {
                e.preventDefault();
                pick(o);
              }}
              onMouseEnter={() => setActive(i)}
              className={cn("cursor-pointer px-3 py-2", i === active && "bg-teal-50", o.kode === value && "font-semibold text-teal-900")}
            >
              {o.nama}
            </li>
          ))}
          {canOther && (
            <li
              id={`${listId}-${shown.length}`}
              role="option"
              aria-selected={false}
              onMouseDown={(e) => {
                e.preventDefault();
                keepTyped();
              }}
              onMouseEnter={() => setActive(shown.length)}
              className={cn("cursor-pointer border-t border-line px-3 py-2 text-teal-900", active === shown.length && "bg-teal-50")}
            >
              {t.portal.form.otherUse(typed)}
            </li>
          )}
          {matches.length === 0 && !canOther && <li className="px-3 py-2 text-muted">{c.noMatch}</li>}
          {matches.length > shown.length && <li className="px-3 py-2 text-[12.5px] text-muted">{c.moreMatches(matches.length - shown.length)}</li>}
        </ul>
      )}
    </div>
  );
}

/** Daftar yang dibuat bisa dicari: lebih dari 15 pilihan (daftar kecil seperti agama tetap dropdown biasa). */
export const isLong = (options: readonly unknown[]) => options.length > 15;
