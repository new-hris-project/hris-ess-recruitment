"use client";

import { useEffect, useRef, useState } from "react";
import { Loader2 } from "lucide-react";
import { searchMasterAction } from "@/lib/actions/portal";
import type { Ref } from "@/lib/portal-types";
import { Input } from "@/components/ui";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";

/**
 * Isian cari (kota / institusi). Nilainya kode dari daftar, bukan teks yang diketik: teks yang cocok dengan satu hasil dipilih
 * otomatis saat keluar dari isian; selain itu kandidat diminta memilih dari daftar (teks saja tidak tersimpan).
 * Dengan [onOther]: baris terakhir daftar "Pakai “…”" menyimpan teks yang diketik sebagai "Lainnya" ([other]), kodenya kosong.
 * [list] mencari master portal (dengan token); [search] mengganti pencariannya, mis. server action publik di form lamaran (posisi).
 */
export function SearchSelect({
  id,
  list,
  search,
  value,
  label,
  onChange,
  invalid,
  other,
  onOther,
}: {
  id: string;
  list?: "kota" | "institusi";
  search?: (text: string) => Promise<Ref[]>;
  value: string;
  label?: string;
  onChange: (v: string) => void;
  invalid?: boolean;
  other?: string;
  onOther?: (text: string) => void;
}) {
  const { t } = useI18n();
  const fm = t.portal.form;
  const typedOther = !value && !!other;
  const [query, setQuery] = useState(value ? (label ?? value) : (other ?? ""));
  // nama hasil yang dipilih (atau teks "Lainnya"), untuk tahu apakah teks di isian masih sama dengan nilainya
  const [picked, setPicked] = useState(value ? (label ?? value) : (other ?? ""));
  const [results, setResults] = useState<Ref[]>([]);
  const [open, setOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const seq = useRef(0);
  // pencarian terbaru tanpa memicu efek ulang bila fungsinya dibuat ulang tiap render
  const find = useRef(search);
  useEffect(() => {
    find.current = search;
  }, [search]);
  const unpicked = !open && query.trim() !== "" && query !== picked;

  const pick = (r: Ref) => {
    onChange(r.kode);
    setQuery(r.nama);
    setPicked(r.nama);
    setOpen(false);
  };

  const keepTyped = () => {
    const text = query.trim();
    if (!onOther || !text) return;
    onChange("");
    onOther(text);
    setQuery(text);
    setPicked(text);
    setOpen(false);
  };

  const leave = () => {
    setOpen(false);
    if (query === picked || !query.trim()) return;
    const text = query.trim().toLowerCase();
    const match = results.filter((r) => r.nama.toLowerCase() === text);
    const only = match.length === 1 ? match[0] : results.length === 1 ? results[0] : undefined;
    if (only) pick(only);
  };

  useEffect(() => {
    if (!open || query.trim().length < 2) return;
    const n = ++seq.current;
    const timer = setTimeout(async () => {
      setLoading(true);
      const rows = find.current ? await find.current(query) : list ? await searchMasterAction(list, query) : [];
      if (n === seq.current) {
        setResults(rows);
        setLoading(false);
      }
    }, 250);
    return () => clearTimeout(timer);
  }, [query, open, list]);

  return (
    <div className="relative">
      <Input
        id={id}
        role="combobox"
        aria-expanded={open}
        aria-controls={`${id}-list`}
        aria-invalid={invalid || undefined}
        autoComplete="off"
        value={query}
        placeholder={fm.search}
        onFocus={() => setOpen(true)}
        onBlur={() => setTimeout(leave, 150)}
        onChange={(e) => {
          setQuery(e.target.value);
          setOpen(true);
          // teks diubah = pilihan lama tidak berlaku lagi sampai memilih dari daftar
          if (value) onChange("");
          if (other) onOther?.("");
          setPicked("");
        }}
      />
      {unpicked && <p className="mt-1 text-sm text-danger-dark">{onOther ? fm.pickFromListOrOther : fm.pickFromList}</p>}
      {typedOther && !open && query === picked && <p className="mt-1 text-[12.5px] text-muted">{fm.otherNote}</p>}
      {open && (
        <ul id={`${id}-list`} role="listbox" className="absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-md border border-line bg-white py-1 text-sm shadow-lg">
          {query.trim().length < 2 ? (
            <li className="px-3 py-2 text-muted">{fm.searchMin}</li>
          ) : loading ? (
            <li className="px-3 py-2 text-muted">
              <Loader2 aria-hidden className="inline size-4 animate-spin" />
            </li>
          ) : (
            <>
              {results.length === 0 && <li className="px-3 py-2 text-muted">{fm.noResults}</li>}
              {results.map((r) => (
              <li
                key={r.kode}
                role="option"
                aria-selected={r.kode === value}
                onMouseDown={(e) => {
                  e.preventDefault();
                  pick(r);
                }}
                className={cn("cursor-pointer px-3 py-2 hover:bg-teal-50", r.kode === value && "font-semibold text-teal-900")}
              >
                {r.nama}
              </li>
              ))}
              {onOther && (
                <li
                  role="option"
                  aria-selected={typedOther && query.trim() === other}
                  onMouseDown={(e) => {
                    e.preventDefault();
                    keepTyped();
                  }}
                  className="cursor-pointer border-t border-line px-3 py-2 text-teal-900 hover:bg-teal-50"
                >
                  {fm.otherUse(query.trim())}
                </li>
              )}
            </>
          )}
        </ul>
      )}
    </div>
  );
}
