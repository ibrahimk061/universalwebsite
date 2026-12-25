import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { BlogListView } from "@/components/blog/BlogListView";
import { blogPageNumber, blogPageUrl } from "@/lib/blog";
import { getBlogPage } from "@/lib/catalog";
import { readServerEnv } from "@/lib/env";

// Rendered on first visit, then cached; real 404s for pages past the end.
export const ensureStatic = "navigation";

export async function generateStaticParams(): Promise<{ n: string }[]> {
  // Cache Components needs at least one entry; the placeholder renders a 404 without calling the API.
  return [{ n: "_build-placeholder" }];
}

async function load(segment: string) {
  const page = blogPageNumber(segment);
  if (page === null) return null;
  const result = await getBlogPage(page);
  return result !== null && result.data.length > 0 ? { page, result } : null;
}

export async function generateMetadata({ params }: PageProps<"/blog/page/[n]">): Promise<Metadata> {
  const target = await load((await params).n);
  if (target === null) return { robots: { index: false, follow: false } };
  const { siteIndexable, siteUrl, storeName } = readServerEnv();
  const url = `${siteUrl}${blogPageUrl(target.page)}`;
  return {
    title: `Blog, page ${target.page} | ${storeName}`,
    alternates: { canonical: url },
    robots: { index: siteIndexable, follow: siteIndexable },
    openGraph: { type: "website", url, title: `Blog, page ${target.page} | ${storeName}` },
  };
}

export default async function BlogListPage({ params }: PageProps<"/blog/page/[n]">) {
  const target = await load((await params).n);
  if (target === null) notFound();
  const { siteUrl } = readServerEnv();
  return <BlogListView posts={target.result.data} meta={target.result.meta} siteUrl={siteUrl} />;
}
