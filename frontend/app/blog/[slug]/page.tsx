import type { Metadata } from "next";
import { notFound, permanentRedirect, redirect } from "next/navigation";
import { BlogPostView } from "@/components/blog/BlogPostView";
import { getBlogPost, resolvePath } from "@/lib/catalog";
import { readServerEnv } from "@/lib/env";
import { pageMetadata } from "@/lib/seo";
import { safeHref } from "@/lib/url";

const SEGMENT = /^[a-z0-9][a-z0-9-]{0,190}$/;
// Used only when there is nothing to prerender at build time.
const PLACEHOLDER = "_build-placeholder";

// Fully static per URL, so 404s and 301s get their real status code on the first crawl.
export const ensureStatic = "navigation";

export async function generateStaticParams(): Promise<{ slug: string }[]> {
  return [{ slug: PLACEHOLDER }];
}

type Target =
  | { kind: "post"; data: NonNullable<Awaited<ReturnType<typeof getBlogPost>>> }
  | { kind: "redirect"; to: string; permanent: boolean }
  | null;

async function load(raw: string): Promise<Target> {
  if (raw === PLACEHOLDER) return null;
  const slug = decodeURIComponent(raw).toLowerCase();
  if (!SEGMENT.test(slug)) return null;
  if (slug !== raw) return { kind: "redirect", to: `/blog/${slug}/`, permanent: true };
  const post = await getBlogPost(slug);
  if (post !== null) return { kind: "post", data: post };
  // A renamed post: its old URL redirects to the new one.
  const resolved = await resolvePath(`blog/${slug}`);
  if (resolved?.type === "redirect") {
    const to = safeHref(resolved.redirect_to);
    return to !== null && to.startsWith("/") ? { kind: "redirect", to, permanent: resolved.status === 301 } : null;
  }
  return null;
}

export async function generateMetadata({ params }: PageProps<"/blog/[slug]">): Promise<Metadata> {
  const target = await load((await params).slug);
  if (target === null || target.kind === "redirect") return { robots: { index: false, follow: false } };
  const { siteIndexable, siteUrl } = readServerEnv();
  return pageMetadata(target.data.seo, { siteIndexable, siteUrl, path: target.data.url, image: target.data.image?.url ?? null, type: "article" });
}

export default async function BlogPostPage({ params }: PageProps<"/blog/[slug]">) {
  const target = await load((await params).slug);
  if (target === null) notFound();
  if (target.kind === "redirect") {
    if (target.permanent) permanentRedirect(target.to);
    redirect(target.to);
  }
  const { siteUrl, storeName } = readServerEnv();
  return <BlogPostView post={target.data} siteUrl={siteUrl} storeName={storeName} />;
}
