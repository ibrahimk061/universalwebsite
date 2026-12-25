import { Breadcrumbs } from "@/components/catalog/Breadcrumbs";
import { FaqAccordion } from "@/components/ui/FaqAccordion";
import { StoreImage } from "@/components/ui/StoreImage";
import type { BlogPost } from "@/lib/api/types";
import { articleSchema, blogDate } from "@/lib/blog";
import { jsonLd } from "@/lib/json-ld";

/** A blog article. Body and FAQ HTML are sanitised by the API (RichText::clean). */
export function BlogPostView({ post, siteUrl, storeName }: { post: BlogPost; siteUrl: string; storeName: string }) {
  const date = blogDate(post.published_at);
  return (
    <article className="mx-auto max-w-3xl space-y-8 px-4 py-6">
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLd(articleSchema(post, siteUrl, storeName)) }} />
      <Breadcrumbs
        items={[
          { name: "Blog", url: "/blog/" },
          { name: post.title, url: post.url },
        ]}
        siteUrl={siteUrl}
      />
      <header className="space-y-3">
        <h1 className="font-display text-3xl font-extrabold md:text-4xl">{post.title}</h1>
        <p className="flex flex-wrap gap-x-3 gap-y-1 text-sm text-muted">
          {post.author_name && <span>By {post.author_name}</span>}
          {date !== null && <time dateTime={post.published_at ?? undefined}>{date}</time>}
          <span>{post.reading_minutes} min read</span>
        </p>
      </header>
      {post.image && (
        <div className="relative aspect-[16/9] overflow-hidden rounded-crd bg-primary-soft">
          <StoreImage image={post.image} sizes="(min-width: 768px) 768px, 100vw" priority className="h-full w-full object-cover" />
        </div>
      )}
      {post.body_html && <div className="prose-store" dangerouslySetInnerHTML={{ __html: post.body_html }} />}
      {post.faqs.length > 0 && (
        <section aria-labelledby="faq">
          <h2 id="faq" className="mb-4 font-display text-2xl font-extrabold">
            Common questions
          </h2>
          <FaqAccordion items={post.faqs.map((f) => ({ question: f.question, answer: f.answer_html }))} />
        </section>
      )}
    </article>
  );
}
