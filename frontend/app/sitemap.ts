import type { MetadataRoute } from "next";
import { getSitemap } from "@/lib/catalog";
import { readServerEnv } from "@/lib/env";

/** /sitemap.xml: homepage, visible categories, published products and pages (noindex pages excluded by the API). */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const { siteUrl } = readServerEnv();
  const data = await getSitemap();
  const entry = (url: string, updatedAt: string | null) => ({
    url: `${siteUrl}${url}`,
    lastModified: updatedAt ?? undefined,
  });
  return [
    { url: `${siteUrl}/` },
    ...data.categories.map((c) => entry(c.url, c.updated_at)),
    ...data.products.map((p) => entry(p.url, p.updated_at)),
    ...(data.pages ?? []).map((p) => entry(p.url, p.updated_at)),
  ];
}
