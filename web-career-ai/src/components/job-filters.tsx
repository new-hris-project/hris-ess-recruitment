"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useTransition } from "react";
import { Search, X } from "lucide-react";
import { Select } from "@/components/ui";
import { useI18n } from "@/i18n/client";
import { cn } from "@/lib/format";

type Facet = [string, number][];

/** Filter lowongan via query string — tetap bisa di-share & di-index. */
export function JobFilters({ departments, regions }: { departments: Facet; regions: Facet }) {
  const router = useRouter();
  const params = useSearchParams();
  const [pending, start] = useTransition();
  const { t } = useI18n();
  const tf = t.jobs.filters;

  const apply = (form: HTMLFormElement) => {
    const qs = new URLSearchParams();
    for (const [k, v] of new FormData(form)) if (typeof v === "string" && v.trim()) qs.set(k, v.trim());
    start(() => router.replace(`/jobs${qs.size ? `?${qs}` : ""}`, { scroll: false }));
  };

  const active = ["q", "department", "location", "type"].some((k) => params.get(k));
  const select =
    "h-10 rounded-md border border-line-strong bg-white px-3 text-sm text-ink focus:border-teal-700 focus:ring-2 focus:ring-teal-100 focus:outline-none";

  return (
    <form
      action="/jobs"
      onSubmit={(e) => {
        e.preventDefault();
        apply(e.currentTarget);
      }}
      onChange={(e) => {
        if ((e.target as HTMLElement).tagName === "SELECT") apply(e.currentTarget);
      }}
      className={cn("grid gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_190px_170px_150px_auto]", pending && "opacity-70")}
      role="search"
    >
      <label className="relative">
        <span className="sr-only">{tf.keyword}</span>
        <Search aria-hidden className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-subtle" />
        <input
          name="q"
          defaultValue={params.get("q") ?? ""}
          placeholder={tf.keywordPlaceholder}
          className={cn(select, "w-full pl-9")}
        />
      </label>
      <label>
        <span className="sr-only">{tf.department}</span>
        <Select name="department" defaultValue={params.get("department") ?? ""}>
          <option value="">{tf.allDepartments}</option>
          {departments.map(([d, n]) => (
            <option key={d} value={d}>
              {d} ({n})
            </option>
          ))}
        </Select>
      </label>
      <label>
        <span className="sr-only">{tf.location}</span>
        <Select name="location" defaultValue={params.get("location") ?? ""}>
          <option value="">{tf.allLocations}</option>
          {regions.map(([r, n]) => (
            <option key={r} value={r}>
              {r} ({n})
            </option>
          ))}
        </Select>
      </label>
      <label>
        <span className="sr-only">{tf.type}</span>
        <Select name="type" defaultValue={params.get("type") ?? ""}>
          <option value="">{tf.allTypes}</option>
          {Object.entries(t.employment).map(([k, v]) => (
            <option key={k} value={k}>
              {v}
            </option>
          ))}
        </Select>
      </label>
      <div className="flex gap-2">
        <button className="h-10 flex-1 rounded-md bg-teal-900 px-4 text-sm font-semibold text-white hover:bg-teal-800 lg:flex-none">
          {tf.search}
        </button>
        {active && (
          <button
            type="button"
            onClick={(e) => {
              // isian tidak dikontrol React: kosongkan juga, supaya tidak menampilkan filter yang sudah dihapus
              for (const el of e.currentTarget.form?.querySelectorAll<HTMLInputElement | HTMLSelectElement>("input, select") ?? []) el.value = "";
              start(() => router.replace("/jobs", { scroll: false }));
            }}
            className="inline-flex h-10 items-center gap-1 rounded-md px-3 text-sm font-medium text-secondary hover:bg-surface-muted"
          >
            <X aria-hidden className="size-4" /> {tf.reset}
          </button>
        )}
      </div>
    </form>
  );
}
