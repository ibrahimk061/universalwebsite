import type { Metadata } from "next";
import type { Seo } from "@/lib/api/types";

/**
 * Page metadata from the API's SEO block. While the site is not yet
 * indexable (SITE_INDEXABLE) every page stays noindex, whatever staff set.
 */
export function pageMetadata(
  seo: Seo,
  opts: { siteIndexable: boolean; siteUrl: string; path: string; image?: string | null; type?: "website" | "article" },
): Metadata {
  const robots = seo.robots.toLowerCase();
  const index = opts.siteIndexable && !robots.includes("noindex");
  const follow = opts.siteIndexable && !robots.includes("nofollow");
  // Canonical always on this storefront's origin, at the page's clean URL (no filters or tracking).
  const canonical = `${opts.siteUrl}${opts.path}`;
  return {
    title: seo.title,
    description: seo.description ?? undefined,
    alternates: { canonical },
    robots: { index, follow },
    openGraph: {
      type: opts.type ?? "website",
      url: canonical,
      title: seo.og_title ?? seo.title,
      description: seo.og_description ?? seo.description ?? undefined,
      images: opts.image ? [{ url: opts.image }] : undefined,
    },
  };
}

/** Money amount (paisa) as a schema.org decimal string. */
export function decimalPrice(paisa: number): string {
  return (paisa / 100).toFixed(2);
}
