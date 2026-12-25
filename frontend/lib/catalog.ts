import "server-only";
import { cacheLife, cacheTag } from "next/cache";
import { ApiError, apiFetch } from "@/lib/api/client";
import type { BlogCard, BlogPost, CategoryDetail, ContentPage, Paginated, ProductCard, ProductDetail, ResolvedPath, ReviewPage, ShippingArea, SitemapData } from "@/lib/api/types";

/**
 * Cached catalogue reads. Prices and stock status change during the day,
 * so entries are refreshed every minute (tags let Laravel drop them sooner).
 * A 404 from the API becomes null; other failures throw so a broken
 * response is never cached and the error page is shown instead.
 */

async function orNull<T>(request: Promise<T>): Promise<T | null> {
  try {
    return await request;
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) return null;
    throw error;
  }
}

/** What a root-level path is (category, product or old URL). Null = not found. */
export async function resolvePath(path: string): Promise<ResolvedPath | null> {
  "use cache";
  cacheTag("categories", "products", "pages");
  cacheLife("minutes");
  const body = await orNull(apiFetch<{ data: ResolvedPath }>(`/resolve?path=${encodeURIComponent(path)}`));
  return body?.data ?? null;
}

export async function getCategory(path: string): Promise<CategoryDetail | null> {
  "use cache";
  cacheTag("categories", "products");
  cacheLife("minutes");
  const body = await orNull(apiFetch<{ data: CategoryDetail }>(`/categories/${path.split("/").map(encodeURIComponent).join("/")}`));
  return body?.data ?? null;
}

/** A filtered or later page of a category listing. `query` comes from lib/listing.ts apiQuery(). */
export async function getListing(query: string): Promise<Paginated<ProductCard> | null> {
  "use cache";
  cacheTag("products");
  cacheLife("minutes");
  return orNull(apiFetch<Paginated<ProductCard>>(`/products?${query}`));
}

export async function getProduct(slug: string): Promise<ProductDetail | null> {
  "use cache";
  // "pages": the Shipping & Return / Warranty tabs can show a content page's text.
  cacheTag("products", "pages");
  cacheLife("minutes");
  const body = await orNull(apiFetch<{ data: ProductDetail }>(`/products/${encodeURIComponent(slug)}`));
  return body?.data ?? null;
}

/** Approved reviews of a product, newest first, with the star summary. Moderation drops the "products" tag. */
export async function getReviews(slug: string, page = 1): Promise<ReviewPage | null> {
  "use cache";
  cacheTag("products");
  cacheLife("minutes");
  return orNull(apiFetch<ReviewPage>(`/products/${encodeURIComponent(slug)}/reviews?page=${page}`));
}

/** A published content page (delivery, returns, privacy …). Null = not found or draft. */
export async function getPage(slug: string): Promise<ContentPage | null> {
  "use cache";
  cacheTag("pages");
  cacheLife("minutes");
  const body = await orNull(apiFetch<{ data: ContentPage }>(`/pages/${encodeURIComponent(slug)}`));
  return body?.data ?? null;
}

/** One page of published blog posts, newest first. Later pages throw when the API fails. */
export async function getBlogPage(page: number): Promise<Paginated<BlogCard> | null> {
  "use cache";
  cacheTag("pages");
  cacheLife("minutes");
  return orNull(apiFetch<Paginated<BlogCard>>(`/blog?page=${page}`));
}

/** The first blog page for /blog/. Null when the API is unreachable (also at build time); retried within minutes. */
export async function getBlogFirstPage(): Promise<Paginated<BlogCard> | null> {
  "use cache";
  cacheTag("pages");
  cacheLife("minutes");
  try {
    return await apiFetch<Paginated<BlogCard>>("/blog?page=1");
  } catch (error) {
    console.error("GET /blog failed", error instanceof Error ? error.message : error);
    return null;
  }
}

/** A published blog post. Null = not found, draft or scheduled for later. */
export async function getBlogPost(slug: string): Promise<BlogPost | null> {
  "use cache";
  cacheTag("pages");
  cacheLife("minutes");
  const body = await orNull(apiFetch<{ data: BlogPost }>(`/blog/${encodeURIComponent(slug)}`));
  return body?.data ?? null;
}

/** Top-level categories (name and path). Empty when the API is unreachable. */
export async function getTopCategories(): Promise<{ name: string; path: string }[]> {
  "use cache";
  cacheTag("categories");
  cacheLife("minutes");
  try {
    const body = await apiFetch<{ data: { name: string; path: string }[] }>("/categories");
    return body.data.map((c) => ({ name: c.name, path: c.path }));
  } catch {
    return [];
  }
}

/** Top-level category paths, prerendered at build time. */
export async function getTopCategoryPaths(): Promise<string[]> {
  return (await getTopCategories()).map((c) => c.path);
}

export async function getSitemap(): Promise<SitemapData> {
  "use cache";
  cacheTag("categories", "products", "pages");
  cacheLife("hours");
  try {
    return (await apiFetch<{ data: SitemapData }>("/sitemap")).data;
  } catch {
    return { categories: [], products: [], pages: [] };
  }
}

/** Districts and police stations for the checkout address (GET /shipping/areas). Empty when the API is unreachable. */
export async function getShippingAreas(): Promise<ShippingArea[]> {
  "use cache";
  cacheTag("shipping");
  cacheLife("hours");
  try {
    return (await apiFetch<{ data: ShippingArea[] }>("/shipping/areas")).data;
  } catch {
    return [];
  }
}
