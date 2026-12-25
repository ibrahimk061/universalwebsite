import Link from "next/link";
import { BlogCardView } from "@/components/blog/BlogCardView";
import { Breadcrumbs } from "@/components/catalog/Breadcrumbs";
import { Icon } from "@/components/ui/Icon";
import type { BlogCard, PageMeta } from "@/lib/api/types";
import { blogPageUrl } from "@/lib/blog";

export function BlogListView({
  posts,
  meta,
  siteUrl,
  unavailable = false,
}: {
  posts: BlogCard[];
  meta: PageMeta;
  siteUrl: string;
  unavailable?: boolean;
}) {
  const page = meta.current_page;
  const link = "flex min-h-11 items-center gap-1 rounded-ctl px-4 font-semibold hover:bg-primary-soft";
  return (
    <div className="mx-auto max-w-7xl space-y-6 px-4 py-6">
      <Breadcrumbs
        items={page > 1 ? [{ name: "Blog", url: "/blog/" }, { name: `Page ${page}`, url: blogPageUrl(page) }] : [{ name: "Blog", url: "/blog/" }]}
        siteUrl={siteUrl}
      />
      <h1 className="font-display text-3xl font-extrabold md:text-4xl">Blog</h1>
      {posts.length === 0 ? (
        <p className="rounded-crd bg-primary-soft p-6 text-muted">
          {unavailable ? "Articles could not be loaded right now. Please try again in a few minutes." : "No articles yet. Please check back soon."}
        </p>
      ) : (
        <ul className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
          {posts.map((post, i) => (
            <li key={post.id} className="flex">
              <BlogCardView post={post} priority={page === 1 && i < 3} />
            </li>
          ))}
        </ul>
      )}
      {meta.last_page > 1 && (
        <nav aria-label="Pages" className="flex items-center justify-between">
          {page > 1 ? (
            <Link href={blogPageUrl(page - 1)} className={link}>
              <Icon name="chevron-left" /> Newer articles
            </Link>
          ) : (
            <span />
          )}
          <span className="text-sm text-muted">
            Page {page} of {meta.last_page}
          </span>
          {page < meta.last_page ? (
            <Link href={blogPageUrl(page + 1)} className={link}>
              Older articles <Icon name="chevron-right" />
            </Link>
          ) : (
            <span />
          )}
        </nav>
      )}
    </div>
  );
}
