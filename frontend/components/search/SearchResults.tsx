"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { ProductGrid } from "@/components/catalog/ProductGrid";
import type { PageMeta, ProductCard } from "@/lib/api/types";
import { pageWindow } from "@/lib/listing";
import {
  isSearchable,
  parseSearch,
  SEARCH_SORTS,
  searchHref,
  searchQueryString,
  type SearchSort,
} from "@/lib/search";
import { rememberSearch } from "@/components/search/recent";
import { track } from "@/lib/tracking/client";

type Result =
  | { key: string; products: ProductCard[]; meta: PageMeta }
  | { key: string; error: string };

/**
 * Search results, read from the URL in the browser and loaded from
 * /api/search/. The page itself is a static, noindex shell.
 */
export function SearchResults({
  cardStyle,
  categories,
}: {
  cardStyle: string;
  categories: { name: string; path: string }[];
}) {
  const router = useRouter();
  const query = parseSearch(useSearchParams());
  const searchable = isSearchable(query.q);
  const key = searchQueryString(query);
  const lastTerm = useRef<string | null>(null);
  const [result, setResult] = useState<Result | null>(null);

  useEffect(() => {
    if (!searchable) return;
    const controller = new AbortController();
    fetch(`/api/search/?${key}`, { signal: controller.signal })
      .then(async (res) => {
        if (res.status === 429)
          return setResult({
            key,
            error:
              "You’re searching very fast. Please wait a moment and try again.",
          });
        if (!res.ok) throw new Error(String(res.status));
        const body = (await res.json()) as {
          data: ProductCard[];
          meta: PageMeta;
        };
        setResult({ key, products: body.data, meta: body.meta });
        if (body.meta.total > 0) rememberSearch(query.q);
        // One search event per term, not per sort/filter/page change.
        if (lastTerm.current !== query.q) {
          lastTerm.current = query.q;
          track("search", { search_term: query.q });
        }
      })
      .catch((error: unknown) => {
        if (!(error instanceof DOMException && error.name === "AbortError"))
          setResult({
            key,
            error: "We couldn’t search right now. Please try again.",
          });
      });
    return () => controller.abort();
    // query.q is part of key.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, searchable]);

  if (!searchable) {
    return (
      <div className="space-y-6">
        <h1 className="font-display text-3xl font-extrabold">Search</h1>
        <p className="text-muted">
          Type at least 2 letters in the search box to find products, brands or
          product codes.
        </p>
        <Browse categories={categories} />
      </div>
    );
  }

  const current = result?.key === key ? result : null;
  const loading = current === null;
  const error = current !== null && "error" in current ? current.error : null;
  const products =
    current !== null && !("error" in current) ? current.products : [];
  const meta = current !== null && !("error" in current) ? current.meta : null;
  const lastPage = Math.min(meta?.last_page ?? 1, 100);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="font-display text-3xl font-extrabold">
            Results for “<span className="break-all">{query.q}</span>”
          </h1>
          <p className="mt-1 text-muted" aria-live="polite">
            {loading
              ? "Searching…"
              : meta
                ? `${meta.total} ${meta.total === 1 ? "product" : "products"}`
                : ""}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-4">
          <label className="flex items-center gap-2">
            <input
              type="checkbox"
              className="size-5 accent-[var(--c-primary)]"
              checked={query.inStock}
              onChange={(e) =>
                router.push(
                  searchHref(query, { inStock: e.target.checked, page: 1 }),
                  { scroll: false },
                )
              }
            />
            In stock only
          </label>
          <label className="flex items-center gap-2">
            <span>Sort</span>
            <select
              className="h-11 rounded-ctl border border-line bg-surface px-3"
              value={query.sort}
              onChange={(e) =>
                router.push(
                  searchHref(query, {
                    sort: e.target.value as SearchSort,
                    page: 1,
                  }),
                  { scroll: false },
                )
              }
            >
              {Object.entries(SEARCH_SORTS).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </select>
          </label>
        </div>
      </div>

      <div aria-busy={loading}>
        {error !== null ? (
          <p
            role="alert"
            className="rounded-crd bg-surface p-8 text-center ring-1 ring-line"
          >
            {error}
          </p>
        ) : loading ? (
          <ul
            className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:gap-5 xl:grid-cols-4"
            aria-label="Loading products"
          >
            {Array.from({ length: 8 }, (_, i) => (
              <li
                key={i}
                className="aspect-[3/4] animate-pulse rounded-crd bg-primary-soft"
              />
            ))}
          </ul>
        ) : products.length === 0 ? (
          <div className="space-y-4 rounded-crd bg-surface p-8 ring-1 ring-line">
            <p className="text-lg font-semibold">
              No products match “{query.q}”.
            </p>
            <ul className="list-disc space-y-1 pl-5 text-muted">
              <li>Check the spelling, or try fewer or more general words.</li>
              {query.inStock && (
                <li>
                  <Link
                    className="text-primary underline"
                    href={searchHref(query, { inStock: false, page: 1 })}
                  >
                    Include out-of-stock products
                  </Link>
                </li>
              )}
            </ul>
            <Browse categories={categories} />
          </div>
        ) : (
          <>
            <ProductGrid products={products} cardStyle={cardStyle} listName="Search results" />
            {lastPage > 1 && (
              <nav aria-label="Pages" className="mt-8 flex justify-center">
                <ul className="flex flex-wrap items-center gap-1">
                  {pageWindow(Math.min(query.page, lastPage), lastPage).map(
                    (page, i) =>
                      page === null ? (
                        <li
                          key={`gap-${i}`}
                          aria-hidden="true"
                          className="px-2 text-muted"
                        >
                          …
                        </li>
                      ) : (
                        <li key={page}>
                          <Link
                            href={searchHref(query, { page })}
                            prefetch={false}
                            aria-current={
                              page === query.page ? "page" : undefined
                            }
                            className={`flex min-h-11 min-w-11 items-center justify-center rounded-ctl px-3 font-semibold ${page === query.page ? "bg-primary text-on-primary" : "hover:bg-primary-soft"}`}
                          >
                            {page}
                          </Link>
                        </li>
                      ),
                  )}
                </ul>
              </nav>
            )}
          </>
        )}
      </div>
    </div>
  );
}

function Browse({
  categories,
}: {
  categories: { name: string; path: string }[];
}) {
  if (categories.length === 0) return null;
  return (
    <div>
      <p className="font-semibold">Or browse:</p>
      <ul className="mt-2 flex flex-wrap gap-2">
        {categories.map((c) => (
          <li key={c.path}>
            <Link
              href={`/${c.path}/`}
              className="inline-flex min-h-11 items-center rounded-full bg-primary-soft px-4 font-semibold text-primary hover:underline"
            >
              {c.name}
            </Link>
          </li>
        ))}
      </ul>
    </div>
  );
}
