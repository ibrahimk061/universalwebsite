"use client";

import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { Filters } from "@/components/catalog/Filters";
import { Pagination } from "@/components/catalog/Pagination";
import { ProductGrid } from "@/components/catalog/ProductGrid";
import type { ListingFilters, PageMeta, ProductCard } from "@/lib/api/types";
import { isDefaultListing, listingHref, parseListing, type SearchParams } from "@/lib/listing";

type Result = { key: string; products: ProductCard[]; meta: PageMeta } | { key: string; error: true };

/**
 * Category product list. The default first page comes with the (static,
 * cached) page HTML, so crawlers and first paint get real products.
 * Filters, sort and later pages are read from the URL in the browser and
 * loaded from /api/listing/ (server-cached), which keeps the category page
 * itself fully static with correct 404/301 status codes.
 */
export function Listing({
  basePath,
  categoryPath,
  filters,
  initialProducts,
  initialMeta,
  cardStyle,
  listName,
}: {
  basePath: string;
  listName?: string;
  categoryPath: string;
  filters: ListingFilters;
  initialProducts: ProductCard[];
  initialMeta: PageMeta | null;
  cardStyle: string;
}) {
  const params = useSearchParams();
  const sp: SearchParams = {};
  params.forEach((value, key) => {
    const prev = sp[key];
    sp[key] = prev === undefined ? value : [...(Array.isArray(prev) ? prev : [prev]), value];
  });
  const query = parseListing(sp, filters.attributes.map((a) => a.slug));
  const isDefault = isDefaultListing(query);
  // Normalised, so equivalent URLs share one request.
  const key = listingHref("", query).replace(/^\?/, "");
  const [result, setResult] = useState<Result | null>(null);

  useEffect(() => {
    if (isDefault) return;
    const controller = new AbortController();
    fetch(`/api/listing/?category=${encodeURIComponent(categoryPath)}&${key}`, { signal: controller.signal })
      .then((res) => (res.ok ? res.json() : Promise.reject(new Error(String(res.status)))))
      .then((body: { data: ProductCard[]; meta: PageMeta }) => setResult({ key, products: body.data, meta: body.meta }))
      .catch((error: unknown) => {
        if (!(error instanceof DOMException && error.name === "AbortError")) setResult({ key, error: true });
      });
    return () => controller.abort();
  }, [categoryPath, key, isDefault]);

  const current = isDefault ? { key, products: initialProducts, meta: initialMeta } : result?.key === key ? result : null;
  const loading = current === null;
  const failed = current !== null && "error" in current;
  const products = current !== null && !("error" in current) ? current.products : [];
  const meta = current !== null && !("error" in current) ? current.meta : null;

  return (
    <>
      {/* Remount on URL change so the form shows the current choices. */}
      <Filters key={key} basePath={basePath} filters={filters} query={query} total={meta?.total ?? products.length} loading={loading}>
        <div className="mt-2" aria-busy={loading}>
          {failed ? (
            <p role="alert" className="rounded-crd bg-surface p-8 text-center ring-1 ring-line">
              We couldn’t load these products. Please try again.
            </p>
          ) : loading ? (
            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:gap-5 xl:grid-cols-4" aria-label="Loading products">
              {Array.from({ length: 8 }, (_, i) => (
                <li key={i} className="aspect-[3/4] animate-pulse rounded-crd bg-primary-soft" />
              ))}
            </ul>
          ) : (
            <>
              <ProductGrid products={products} cardStyle={cardStyle} listName={listName} />
              <Pagination basePath={basePath} query={query} lastPage={meta?.last_page ?? 1} />
            </>
          )}
        </div>
      </Filters>
    </>
  );
}
