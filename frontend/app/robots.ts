import type { MetadataRoute } from "next";
import { readServerEnv } from "@/lib/env";

/** robots.txt: everything blocked until SITE_INDEXABLE=true; private pages always blocked (CLAUDE.md §7). */
export default function robots(): MetadataRoute.Robots {
  const { siteIndexable, siteUrl } = readServerEnv();
  if (!siteIndexable) {
    return { rules: { userAgent: "*", disallow: "/" } };
  }
  return {
    rules: {
      userAgent: "*",
      allow: "/",
      disallow: ["/api/", "/cart/", "/checkout/", "/account/", "/search/", "/order/", "/*?*sort=", "/*?*q="],
    },
    sitemap: `${siteUrl}/sitemap.xml`,
  };
}
