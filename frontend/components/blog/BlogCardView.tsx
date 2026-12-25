import Link from "next/link";
import { StoreImage } from "@/components/ui/StoreImage";
import type { BlogCard } from "@/lib/api/types";
import { blogDate } from "@/lib/blog";

export function BlogCardView({ post, priority = false }: { post: BlogCard; priority?: boolean }) {
  const date = blogDate(post.published_at);
  return (
    <article className="group flex flex-col overflow-hidden rounded-crd border border-line bg-surface">
      {post.image && (
        <Link href={post.url} tabIndex={-1} aria-hidden="true" className="relative block aspect-[16/10] overflow-hidden bg-primary-soft">
          <StoreImage
            image={post.image}
            sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw"
            priority={priority}
            className="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
          />
        </Link>
      )}
      <div className="flex flex-1 flex-col gap-2 p-4">
        {date !== null && (
          <p className="text-sm text-muted">
            <time dateTime={post.published_at ?? undefined}>{date}</time>
          </p>
        )}
        <h2 className="font-display text-lg font-extrabold leading-snug">
          <Link href={post.url} className="hover:text-primary focus-visible:text-primary">
            {post.title}
          </Link>
        </h2>
        {post.excerpt && <p className="line-clamp-3 text-sm text-muted">{post.excerpt}</p>}
      </div>
    </article>
  );
}
