"use client";

import { Children, isValidElement, useId, useLayoutEffect, useEffect, useRef, useState, type ComponentProps, type KeyboardEvent, type ReactNode } from "react";
import { Check, ChevronDown } from "lucide-react";
import { cn } from "@/lib/format";
import { control } from "./control";

type Item = { value: string; label: string; disabled: boolean };

const textOf = (node: ReactNode): string =>
  Children.toArray(node)
    .map((n) => (isValidElement<{ children?: ReactNode }>(n) ? textOf(n.props.children) : String(n)))
    .join("");

/** Daftar pilihan dari elemen <option> yang ditulis di dalam <Select>. */
const itemsOf = (node: ReactNode): Item[] =>
  Children.toArray(node).flatMap((n) => {
    if (!isValidElement<ComponentProps<"option">>(n)) return [];
    if (n.type !== "option") return itemsOf(n.props.children);
    const label = textOf(n.props.children).trim();
    return [{ value: String(n.props.value ?? label), label, disabled: !!n.props.disabled }];
  });

const useIsoLayoutEffect = typeof window === "undefined" ? useEffect : useLayoutEffect;

/**
 * Dropdown bergaya situs. Cara pakainya sama dengan <select> biasa: <select> asli tetap ada (tersembunyi) sebagai
 * pemegang nilai, jadi `name`, `value`, `defaultValue`, `onChange`, dan register() react-hook-form bekerja seperti biasa.
 * Daftarnya memakai popover supaya tidak terpotong tabel atau kartu yang overflow-nya tersembunyi.
 */
export function Select({
  className,
  id,
  children,
  disabled,
  "aria-label": ariaLabel,
  "aria-invalid": ariaInvalid,
  "aria-describedby": ariaDescribedby,
  ref,
  ...props
}: ComponentProps<"select">) {
  const items = itemsOf(children);
  const listId = `${useId()}-list`;
  const native = useRef<HTMLSelectElement | null>(null);
  const button = useRef<HTMLButtonElement>(null);
  const list = useRef<HTMLUListElement>(null);
  const typed = useRef({ text: "", at: 0 });
  const [value, setValue] = useState(String(props.value ?? props.defaultValue ?? items[0]?.value ?? ""));
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const selected = items.find((i) => i.value === value) ?? items[0];

  // nilai <select> asli bisa berubah dari luar (props, react-hook-form): teks tombol selalu mengikutinya
  useIsoLayoutEffect(() => {
    if (native.current && native.current.value !== value) setValue(native.current.value);
  });

  useIsoLayoutEffect(() => {
    const ul = list.current;
    const btn = button.current;
    if (!open || !ul || !btn) return;
    const place = () => {
      const r = btn.getBoundingClientRect();
      const below = window.innerHeight - r.bottom - 12;
      const above = r.top - 12;
      ul.style.minWidth = `${r.width}px`;
      ul.style.maxWidth = `${Math.min(window.innerWidth - 16, Math.max(r.width, 360))}px`;
      ul.style.maxHeight = "256px";
      const up = below < Math.min(ul.offsetHeight, 256) && above > below;
      ul.style.maxHeight = `${Math.max(96, Math.min(256, up ? above : below))}px`;
      ul.style.top = `${up ? r.top - ul.offsetHeight - 4 : r.bottom + 4}px`;
      ul.style.left = `${Math.max(8, Math.min(r.left, window.innerWidth - ul.offsetWidth - 8))}px`;
    };
    ul.showPopover?.();
    place();
    ul.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: "nearest" });
    window.addEventListener("scroll", place, true);
    window.addEventListener("resize", place);
    return () => {
      window.removeEventListener("scroll", place, true);
      window.removeEventListener("resize", place);
    };
  }, [open]);

  const show = () => {
    setActive(Math.max(0, items.findIndex((i) => i.value === value)));
    setOpen(true);
  };
  const pick = (item?: Item) => {
    setOpen(false);
    const el = native.current;
    if (!el || !item || item.disabled || item.value === el.value) return;
    // lewat event asli, supaya onChange React, react-hook-form, dan onChange milik <form> ikut terpanggil
    el.value = item.value;
    el.dispatchEvent(new Event("change", { bubbles: true }));
    setValue(el.value);
  };
  const move = (to: number) => {
    const next = Math.max(0, Math.min(items.length - 1, to));
    setActive(next);
    list.current?.children[next]?.scrollIntoView({ block: "nearest" });
  };
  const onKeyDown = (e: KeyboardEvent) => {
    if (e.key === "Tab") return open ? pick(items[active]) : undefined;
    if (e.key === "Escape") {
      if (!open) return;
      e.preventDefault();
      return setOpen(false);
    }
    if (["ArrowDown", "ArrowUp", "Home", "End"].includes(e.key)) {
      e.preventDefault();
      if (!open) return show();
      return move({ ArrowDown: active + 1, ArrowUp: active - 1, Home: 0, End: items.length - 1 }[e.key]!);
    }
    const typing = typed.current.text !== "" && Date.now() - typed.current.at < 600;
    if (e.key === "Enter" || (e.key === " " && !typing)) {
      e.preventDefault();
      return open ? pick(items[active]) : show();
    }
    if (e.key.length !== 1 || e.ctrlKey || e.metaKey || e.altKey) return;
    // ketik huruf awal untuk melompat ke pilihannya, seperti <select> bawaan
    e.preventDefault();
    typed.current = { text: (typing ? typed.current.text : "") + e.key.toLowerCase(), at: Date.now() };
    const hit = items.findIndex((i) => i.label.toLowerCase().startsWith(typed.current.text));
    if (!open) setOpen(true);
    if (hit >= 0) move(hit);
  };

  return (
    <div className="relative">
      <button
        ref={button}
        type="button"
        id={id}
        role="combobox"
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={listId}
        aria-activedescendant={open ? `${listId}-${active}` : undefined}
        aria-label={ariaLabel}
        aria-invalid={ariaInvalid}
        aria-describedby={ariaDescribedby}
        disabled={disabled}
        onClick={() => (open ? setOpen(false) : show())}
        onKeyDown={onKeyDown}
        onBlur={() => setOpen(false)}
        className={cn(
          control,
          !/(^|\s)h-/.test(className ?? "") && "h-10",
          "block truncate pr-9 text-left disabled:cursor-not-allowed",
          !selected?.value && "text-subtle",
          className,
        )}
      >
        {selected?.label || " "}
      </button>
      <ChevronDown
        aria-hidden
        className={cn("pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted transition-transform", open && "rotate-180")}
      />
      <select
        {...props}
        ref={(el) => {
          native.current = el;
          if (typeof ref === "function") return ref(el);
          if (ref) ref.current = el;
        }}
        disabled={disabled}
        aria-hidden
        tabIndex={-1}
        onFocus={() => button.current?.focus()}
        className="pointer-events-none absolute inset-x-0 bottom-0 h-px w-full opacity-0"
      >
        {children}
      </select>
      {open && (
        <ul
          ref={list}
          id={listId}
          role="listbox"
          popover="manual"
          // klik di daftar tidak memindahkan fokus dan tidak memicu <label> pembungkus
          onMouseDown={(e) => e.preventDefault()}
          onClick={(e) => e.preventDefault()}
          className="fixed inset-auto m-0 overflow-auto rounded-md border border-line bg-white py-1 text-sm font-normal text-ink shadow-lg"
        >
          {items.map((o, i) => (
            <li
              key={`${o.value}-${i}`}
              id={`${listId}-${i}`}
              role="option"
              aria-selected={o.value === value}
              aria-disabled={o.disabled || undefined}
              onClick={() => pick(o)}
              onMouseMove={() => i !== active && setActive(i)}
              className={cn(
                "flex min-h-9 cursor-pointer items-center justify-between gap-3 px-3 py-2 text-left",
                i === active && "bg-teal-50",
                o.value === value && "font-semibold text-teal-900",
                o.disabled && "cursor-not-allowed text-subtle",
              )}
            >
              <span>{o.label}</span>
              {o.value === value && <Check aria-hidden className="size-4 shrink-0 text-teal-900" />}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
