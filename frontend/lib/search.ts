/**
 * Search page state in the storefront URL, e.g. /search/?q=romper&sort=price_asc&in_stock=1&page=2.
 * Anything unknown or malformed is dropped, so odd URLs cannot reach the API.
 */

export const SEARCH_SORTS = {
  relevance: "Best match",
  newest: "Newest",
  price_asc: "Price: low to high",
  price_desc: "Price: high to low",
} as const;
export type SearchSort = keyof typeof SEARCH_SORTS;

export const SEARCH_MIN = 2;
export const SEARCH_MAX = 100;
export const SEARCH_MAX_PAGE = 100;
export const PER_PAGE_SEARCH = 24;

export type SearchQuery = {
  q: string;
  sort: SearchSort;
  inStock: boolean;
  page: number;
};

type Params = { get(name: string): string | null };

/** Collapses whitespace and cuts to the API's maximum length. */
export function cleanTerm(raw: string): string {
  return raw.replace(/\s+/g, " ").trim().slice(0, SEARCH_MAX);
}

export function parseSearch(params: Params): SearchQuery {
  const q = cleanTerm(params.get("q") ?? "");
  const sortRaw = params.get("sort") ?? "";
  const pageRaw = params.get("page") ?? "";
  const page = /^\d{1,4}$/.test(pageRaw)
    ? Math.min(Math.max(Number(pageRaw), 1), SEARCH_MAX_PAGE)
    : 1;
  return {
    q,
    sort: sortRaw in SEARCH_SORTS ? (sortRaw as SearchSort) : "relevance",
    inStock: params.get("in_stock") === "1",
    page,
  };
}

export function isSearchable(q: string): boolean {
  return q.length >= SEARCH_MIN && q.length <= SEARCH_MAX;
}

/** Query string with defaults left out (stable order). */
export function searchQueryString(
  s: SearchQuery,
  change: Partial<SearchQuery> = {},
): string {
  const next = { ...s, ...change };
  const p = new URLSearchParams();
  p.set("q", next.q);
  if (next.sort !== "relevance") p.set("sort", next.sort);
  if (next.inStock) p.set("in_stock", "1");
  if (next.page > 1) p.set("page", String(next.page));
  return p.toString();
}

export function searchHref(
  s: SearchQuery,
  change: Partial<SearchQuery> = {},
): string {
  return `/search/?${searchQueryString(s, change)}`;
}
