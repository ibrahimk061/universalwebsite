/**
 * Category listing state in the storefront URL, e.g.
 * /baby/clothing/?brand=acme&size=0-3m&min=500&max=1500&in_stock=1&sort=price_asc&page=2
 * Prices in the URL are whole taka; the API takes paisa. Anything unknown
 * or malformed is dropped, so odd URLs cannot reach the API.
 */

export const SORTS = {
  newest: "Newest",
  price_asc: "Price: low to high",
  price_desc: "Price: high to low",
  best_selling: "Best selling",
} as const;
export type Sort = keyof typeof SORTS;

export const PER_PAGE = 24;
const RESERVED = new Set(["brand", "min", "max", "in_stock", "sort", "page"]);
const SLUG = /^[a-z0-9][a-z0-9-]{0,99}$/;

export type SearchParams = Record<string, string | string[] | undefined>;

export type ListingQuery = {
  brands: string[];
  attrs: Record<string, string[]>;
  min: number | null;
  max: number | null;
  inStock: boolean;
  sort: Sort | null;
  page: number;
};

function values(raw: string | string[] | undefined): string[] {
  const list = Array.isArray(raw) ? raw : raw === undefined ? [] : [raw];
  const out = new Set<string>();
  for (const item of list) {
    for (const part of item.split(",")) {
      const v = part.trim().toLowerCase();
      if (SLUG.test(v)) out.add(v);
    }
  }
  return [...out].slice(0, 20).sort();
}

function taka(raw: string | string[] | undefined): number | null {
  const v = Array.isArray(raw) ? raw[0] : raw;
  if (v === undefined || !/^\d{1,9}$/.test(v)) return null;
  return Number(v);
}

export function parseListing(sp: SearchParams, attributeSlugs: string[]): ListingQuery {
  const attrs: Record<string, string[]> = {};
  for (const slug of [...attributeSlugs].sort()) {
    if (RESERVED.has(slug)) continue;
    const v = values(sp[slug]);
    if (v.length > 0) attrs[slug] = v;
  }
  const sortRaw = Array.isArray(sp.sort) ? sp.sort[0] : sp.sort;
  const pageRaw = Array.isArray(sp.page) ? sp.page[0] : sp.page;
  const page = pageRaw !== undefined && /^\d{1,4}$/.test(pageRaw) ? Math.min(Math.max(Number(pageRaw), 1), 1000) : 1;
  let min = taka(sp.min);
  let max = taka(sp.max);
  if (min !== null && max !== null && min > max) [min, max] = [max, min];

  return {
    brands: values(sp.brand),
    attrs,
    min,
    max,
    inStock: (Array.isArray(sp.in_stock) ? sp.in_stock[0] : sp.in_stock) === "1",
    sort: sortRaw !== undefined && sortRaw in SORTS ? (sortRaw as Sort) : null,
    page,
  };
}

/** True when the URL asks for nothing beyond the category's default first page. */
export function isDefaultListing(q: ListingQuery): boolean {
  return (
    q.brands.length === 0 &&
    Object.keys(q.attrs).length === 0 &&
    q.min === null &&
    q.max === null &&
    !q.inStock &&
    q.sort === null &&
    q.page === 1
  );
}

/** Query string for GET /products (stable order, so equal listings share one cache entry). */
export function apiQuery(categoryPath: string, q: ListingQuery): string {
  const p = new URLSearchParams();
  p.set("category", categoryPath);
  if (q.brands.length) p.set("brand", q.brands.join(","));
  for (const [slug, vals] of Object.entries(q.attrs)) p.set(`attr[${slug}]`, vals.join(","));
  if (q.min !== null) p.set("price_min", String(q.min * 100));
  if (q.max !== null) p.set("price_max", String(q.max * 100));
  if (q.inStock) p.set("in_stock", "1");
  if (q.sort) p.set("sort", q.sort);
  p.set("page", String(q.page));
  p.set("per_page", String(PER_PAGE));
  return p.toString();
}

/** Storefront URL for this listing with some fields changed (pagination and "clear" links). */
export function listingHref(basePath: string, q: ListingQuery, change: Partial<ListingQuery> = {}): string {
  const next = { ...q, ...change };
  const p = new URLSearchParams();
  for (const b of next.brands) p.append("brand", b);
  for (const [slug, vals] of Object.entries(next.attrs)) for (const v of vals) p.append(slug, v);
  if (next.min !== null) p.set("min", String(next.min));
  if (next.max !== null) p.set("max", String(next.max));
  if (next.inStock) p.set("in_stock", "1");
  if (next.sort) p.set("sort", next.sort);
  if (next.page > 1) p.set("page", String(next.page));
  const qs = p.toString();
  return qs ? `${basePath}?${qs}` : basePath;
}

/** Page numbers to show: first, last, current ±1, with null for a gap. */
export function pageWindow(current: number, last: number): (number | null)[] {
  const pages = new Set([1, last, current - 1, current, current + 1].filter((n) => n >= 1 && n <= last));
  const sorted = [...pages].sort((a, b) => a - b);
  const out: (number | null)[] = [];
  sorted.forEach((n, i) => {
    if (i > 0 && n - sorted[i - 1] > 1) out.push(null);
    out.push(n);
  });
  return out;
}
