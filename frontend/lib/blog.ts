import type { BlogPost } from "@/lib/api/types";

const DATE = new Intl.DateTimeFormat("en-GB", {
  day: "numeric",
  month: "long",
  year: "numeric",
  timeZone: "Asia/Dhaka",
});

/** "25 December 2026" in Bangladesh time, or null for a missing/invalid date. */
export function blogDate(iso: string | null): string | null {
  if (iso === null) return null;
  const date = new Date(iso);
  return Number.isNaN(date.getTime()) ? null : DATE.format(date);
}

/** List page number from a URL segment: whole numbers from 2 up (page 1 is /blog/). */
export function blogPageNumber(segment: string): number | null {
  if (!/^[1-9][0-9]{0,3}$/.test(segment)) return null;
  const n = Number(segment);
  return n >= 2 ? n : null;
}

export function blogPageUrl(page: number): string {
  return page <= 1 ? "/blog/" : `/blog/page/${page}/`;
}

/** schema.org Article for a post. Only facts the store entered; no invented ratings or authors. */
export function articleSchema(post: BlogPost, siteUrl: string, storeName: string): Record<string, unknown> {
  const url = `${siteUrl}${post.url}`;
  return {
    "@context": "https://schema.org",
    "@type": "Article",
    headline: post.title.slice(0, 110),
    description: post.seo.description ?? undefined,
    mainEntityOfPage: url,
    url,
    image: post.image ? [post.image.url] : undefined,
    datePublished: post.published_at ?? undefined,
    dateModified: post.updated_at ?? post.published_at ?? undefined,
    author: post.author_name
      ? { "@type": "Person", name: post.author_name }
      : { "@type": "Organization", name: storeName, url: `${siteUrl}/` },
    publisher: { "@type": "Organization", name: storeName, url: `${siteUrl}/` },
  };
}
