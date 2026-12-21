import Link from "next/link";
import type { ReactNode } from "react";
import { FilterPanel } from "@/components/catalog/FilterPanel";
import { AutoSubmit } from "@/components/catalog/AutoSubmit";
import type { ListingFilters } from "@/lib/api/types";
import { SORTS, type ListingQuery } from "@/lib/listing";

/**
 * Filter + sort form (plain GET, so it works without JavaScript). Filtered
 * URLs keep the category canonical, so they never compete in search.
 */
export function Filters({
  basePath,
  filters,
  query,
  total,
  loading = false,
  children,
}: {
  basePath: string;
  filters: ListingFilters;
  query: ListingQuery;
  total: number;
  loading?: boolean;
  /** The product grid: shown beside the filter sidebar on large screens. */
  children?: ReactNode;
}) {
  const hasFilters = query.brands.length > 0 || Object.keys(query.attrs).length > 0 || query.min !== null || query.max !== null || query.inStock;
  const groups = [
    ...(filters.brands.length > 1 ? [{ name: "Brand", key: "brand", values: filters.brands.map((b) => ({ slug: b.slug, label: b.name })), chosen: query.brands }] : []),
    ...filters.attributes.map((a) => ({ name: a.name, key: a.slug, values: a.values, chosen: query.attrs[a.slug] ?? [] })),
  ];

  return (
    <form action={basePath} method="get" aria-label="Filter and sort products">
      <AutoSubmit>
        <div className="lg:grid lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start lg:gap-8">
          <aside aria-label="Filters" className="mb-4 lg:mb-0">
            <FilterPanel className="group rounded-crd bg-surface ring-1 ring-line" open={hasFilters}>
              <summary className="flex cursor-pointer list-none items-center justify-between px-4 py-3 font-semibold">
                Filters{hasFilters && <span className="text-sm font-normal text-primary">Active</span>}
              </summary>
              <div className="grid gap-6 border-t border-line p-4 sm:grid-cols-2 lg:grid-cols-1">
                {groups.map((group) => (
                  <fieldset key={group.key}>
                    <legend className="mb-2 font-semibold">{group.name}</legend>
                    <ul className="max-h-48 space-y-1.5 overflow-y-auto">
                      {group.values.map((value) => (
                        <li key={value.slug}>
                          <label className="flex cursor-pointer items-center gap-2 text-sm">
                            <input
                              type="checkbox"
                              name={group.key}
                              value={value.slug}
                              defaultChecked={group.chosen.includes(value.slug)}
                              className="size-4 accent-[var(--c-primary)]"
                            />
                            {value.label}
                          </label>
                        </li>
                      ))}
                    </ul>
                  </fieldset>
                ))}
                <fieldset>
                  <legend className="mb-2 font-semibold">Price (৳)</legend>
                  <div className="flex items-center gap-2">
                    <label className="sr-only" htmlFor="min">
                      Minimum price
                    </label>
                    <input id="min" name="min" type="number" min={0} inputMode="numeric" placeholder={filters.price.min !== null ? String(Math.floor(filters.price.min / 100)) : "Min"} defaultValue={query.min ?? undefined} className="h-11 w-24 rounded-ctl border border-line bg-background px-2" />
                    <span aria-hidden="true">–</span>
                    <label className="sr-only" htmlFor="max">
                      Maximum price
                    </label>
                    <input id="max" name="max" type="number" min={0} inputMode="numeric" placeholder={filters.price.max !== null ? String(Math.ceil(filters.price.max / 100)) : "Max"} defaultValue={query.max ?? undefined} className="h-11 w-24 rounded-ctl border border-line bg-background px-2" />
                  </div>
                  <label className="mt-4 flex cursor-pointer items-center gap-2 text-sm">
                    <input type="checkbox" name="in_stock" value="1" defaultChecked={query.inStock} className="size-4 accent-[var(--c-primary)]" />
                    In stock only
                  </label>
                </fieldset>
              </div>
              <div className="flex flex-wrap gap-3 px-4 pb-3">
                <button type="submit" className="btn !min-h-10 !py-1.5 text-sm">
                  Apply
                </button>
                {hasFilters && (
                  <Link href={basePath} prefetch={false} className="flex items-center text-sm font-semibold text-primary hover:underline">
                    Clear all
                  </Link>
                )}
              </div>
            </FilterPanel>
          </aside>
          <div>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
              <p className="text-sm text-muted" aria-live="polite">
                {loading ? "Loading products…" : `${total} ${total === 1 ? "product" : "products"}`}
              </p>
              <div className="flex items-center gap-2">
                <label htmlFor="sort" className="text-sm font-semibold">
                  Sort by
                </label>
                <select id="sort" name="sort" defaultValue={query.sort ?? ""} className="h-11 rounded-ctl border border-line bg-surface px-3">
                  <option value="">Featured</option>
                  {Object.entries(SORTS).map(([value, label]) => (
                    <option key={value} value={value}>
                      {label}
                    </option>
                  ))}
                </select>
              </div>
            </div>
            {children}
          </div>
        </div>
      </AutoSubmit>
    </form>
  );
}
