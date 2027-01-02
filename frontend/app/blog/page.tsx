import type { Metadata } from "next";
import { BlogListView } from "@/components/blog/BlogListView";
import { getBlogFirstPage } from "@/lib/catalog";
import { readServerEnv } from "@/lib/env";

export async function generateMetadata(): Promise<Metadata> {
  const { siteIndexable, siteUrl, storeName } = readServerEnv();
  const title = `Blog | ${storeName}`;
  const description = `Articles and guides from ${storeName}.`;
  return {
    // The layout template adds " | store name".
    title: "Blog",
    description,
    alternates: { canonical: `${siteUrl}/blog/` },
    robots: { index: siteIndexable, follow: siteIndexable },
    openGraph: { type: "website", url: `${siteUrl}/blog/`, title, description },
  };
}

export default async function BlogPage() {
  const { siteUrl } = readServerEnv();
  const result = await getBlogFirstPage();
  const meta = result?.meta ?? { current_page: 1, per_page: 12, total: 0, last_page: 1 };
  return <BlogListView posts={result?.data ?? []} meta={meta} siteUrl={siteUrl} unavailable={result === null} />;
}
