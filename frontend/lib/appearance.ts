import "server-only";
import { cacheLife, cacheTag } from "next/cache";
import { draftMode } from "next/headers";
import { apiFetch } from "@/lib/api/client";
import type { Appearance, Section } from "@/lib/api/types";
import { readServerEnv } from "@/lib/env";

/** Cache tags Laravel may revalidate through POST /api/revalidate/. */
export const CACHE_TAGS = ["appearance", "products", "categories", "shipping", "pages"] as const;
export type CacheTag = (typeof CACHE_TAGS)[number];

/**
 * Headers for API reads. In draft mode (an editor opened Appearance → Preview)
 * the storefront server asks Laravel for the draft with the shared secret.
 * Draft mode re-runs cached functions on every request and never stores them.
 */
async function readHeaders(): Promise<HeadersInit> {
  const { isEnabled } = await draftMode();
  const { storefrontSecret } = readServerEnv();
  if (!isEnabled || storefrontSecret === null) {
    return {};
  }
  return { "X-Storefront-Preview": "1", "X-Storefront-Secret": storefrontSecret };
}

/**
 * The store's look, menus, widgets and banners. Cached for a minute and
 * refreshed at once when Laravel calls /api/revalidate/ after a publish.
 * Returns null when the API is unreachable so pages still render a plain
 * shell (and the cache retries within a minute).
 */
export async function getAppearance(): Promise<Appearance | null> {
  "use cache";
  cacheTag("appearance");
  cacheLife("minutes");
  try {
    const body = await apiFetch<{ data: Appearance }>("/appearance", { headers: await readHeaders() });
    return body.data;
  } catch (error) {
    console.error("GET /appearance failed", error instanceof Error ? error.message : error);
    return null;
  }
}

/** Homepage sections with live products and categories. Empty when the API is unreachable. */
export async function getHomeSections(): Promise<Section[]> {
  "use cache";
  cacheTag("appearance", "products", "categories");
  cacheLife("minutes");
  try {
    const body = await apiFetch<{ data: Section[] }>("/sections?page=home", { headers: await readHeaders() });
    return body.data;
  } catch (error) {
    console.error("GET /sections failed", error instanceof Error ? error.message : error);
    return [];
  }
}
