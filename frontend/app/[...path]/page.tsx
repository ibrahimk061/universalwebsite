import type { Metadata } from "next";
import { notFound, permanentRedirect, redirect } from "next/navigation";
import { CategoryView } from "@/components/catalog/CategoryView";
import { ContentPageView } from "@/components/content/ContentPageView";
import { ProductView } from "@/components/product/ProductView";
import { getAppearance } from "@/lib/appearance";
import { getCategory, getPage, getProduct, getReviews, getTopCategoryPaths, resolvePath } from "@/lib/catalog";
import { readServerEnv } from "@/lib/env";
import { pageMetadata } from "@/lib/seo";
import { safeHref } from "@/lib/url";

/**
 * Every root-level store URL (owner decision D-3): /product-name/, /page-name/,
 * /category/, /category/sub/, /category/sub/child/. GET /resolve says which
 * one it is, or that it moved (301) or does not exist (404).
 */

const SEGMENT = /^[a-z0-9][a-z0-9-]{0,190}$/;
// Used only when the API is unreachable at build time (no categories to prerender).
const PLACEHOLDER = "_build-placeholder";

// Fully static per URL: a first visit to an unknown path waits for the render, so 404s and 301s
// get their real status code (search engines see them on the first crawl, not a soft 404).
export const ensureStatic = "navigation";

// Top-level categories are built ahead; everything else renders on first visit and is then cached.
export async function generateStaticParams(): Promise<{ path: string[] }[]> {
  const paths = await getTopCategoryPaths();
  // Cache Components needs at least one entry; the placeholder renders a 404 without calling the API.
  return (paths.length > 0 ? paths : [PLACEHOLDER]).map((p) => ({ path: p.split("/") }));
}

type Target =
  | { kind: "category"; data: NonNullable<Awaited<ReturnType<typeof getCategory>>> }
  | { kind: "product"; data: NonNullable<Awaited<ReturnType<typeof getProduct>>> }
  | { kind: "page"; data: NonNullable<Awaited<ReturnType<typeof getPage>>> }
  | { kind: "redirect"; to: string; permanent: boolean }
  | null;

async function load(segments: string[]): Promise<Target> {
  if (segments.length === 1 && segments[0] === PLACEHOLDER) return null;
  const decoded = segments.map((s) => decodeURIComponent(s).toLowerCase());
  if (decoded.length > 3 || !decoded.every((s) => SEGMENT.test(s))) return null;
  const path = decoded.join("/");
  // One URL per page: /Baby/ → /baby/.
  if (segments.join("/") !== path) return { kind: "redirect", to: `/${path}/`, permanent: true };
  const resolved = await resolvePath(path);
  if (resolved === null) return null;
  if (resolved.type === "redirect") {
    const to = safeHref(resolved.redirect_to);
    return to !== null && to.startsWith("/") ? { kind: "redirect", to, permanent: resolved.status === 301 } : null;
  }
  if (resolved.type === "category") {
    const data = await getCategory(resolved.path);
    return data && { kind: "category", data };
  }
  if (resolved.type === "page") {
    const data = await getPage(resolved.slug);
    return data && { kind: "page", data };
  }
  const data = await getProduct(resolved.slug);
  return data && { kind: "product", data };
}

export async function generateMetadata({ params }: PageProps<"/[...path]">): Promise<Metadata> {
  const target = await load((await params).path);
  if (target === null || target.kind === "redirect") return { robots: { index: false, follow: false } };
  const { siteIndexable, siteUrl } = readServerEnv();
  const image =
    target.kind === "product" ? (target.data.images[0]?.url ?? null) : target.kind === "category" ? (target.data.image?.url ?? null) : null;
  return pageMetadata(target.data.seo, { siteIndexable, siteUrl, path: target.data.url, image, customCanonical: target.kind === "product" });
}

export default async function CatalogPage({ params }: PageProps<"/[...path]">) {
  const target = await load((await params).path);
  if (target === null) notFound();
  if (target.kind === "redirect") {
    if (target.permanent) permanentRedirect(target.to);
    redirect(target.to);
  }
  const { siteUrl } = readServerEnv();

  if (target.kind === "product") {
    // Reviews are extra: if they fail to load the product page still renders.
    const [reviews, appearance] = await Promise.all([getReviews(target.data.slug).catch(() => null), getAppearance()]);
    return <ProductView product={target.data} siteUrl={siteUrl} reviews={reviews} cardStyle={appearance?.design.product_card_style ?? "soft"} />;
  }
  if (target.kind === "page") {
    return <ContentPageView page={target.data} siteUrl={siteUrl} />;
  }
  const appearance = await getAppearance();
  return (
    <CategoryView
      category={target.data}
      siteUrl={siteUrl}
      cardStyle={appearance?.design.product_card_style ?? "soft"}
    />
  );
}
