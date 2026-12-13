import type { Metadata } from "next";
import { Suspense } from "react";
import { SearchResults } from "@/components/search/SearchResults";
import { getAppearance } from "@/lib/appearance";
import { getTopCategories } from "@/lib/catalog";

// Internal search results are never indexed (CLAUDE.md §7); links are still followed.
export const metadata: Metadata = {
  title: "Search",
  robots: { index: false, follow: true },
};

export default async function SearchPage() {
  const [appearance, categories] = await Promise.all([
    getAppearance(),
    getTopCategories(),
  ]);
  return (
    <div className="mx-auto max-w-7xl px-4 py-8">
      <Suspense
        fallback={
          <div
            className="h-40 animate-pulse rounded-crd bg-primary-soft"
            aria-label="Loading search"
          />
        }
      >
        <SearchResults
          cardStyle={appearance?.design.product_card_style ?? "soft"}
          categories={categories}
        />
      </Suspense>
    </div>
  );
}
