import { Breadcrumbs } from "@/components/catalog/Breadcrumbs";
import { FaqAccordion } from "@/components/ui/FaqAccordion";
import type { ContentPage } from "@/lib/api/types";

const UPDATED = new Intl.DateTimeFormat("en-GB", {
  day: "numeric",
  month: "long",
  year: "numeric",
  timeZone: "Asia/Dhaka",
});

/**
 * A content page written by the store (delivery, returns, privacy, terms …).
 * Body and FAQ HTML are sanitised by the API (RichText::clean).
 */
export function ContentPageView({
  page,
  siteUrl,
}: {
  page: ContentPage;
  siteUrl: string;
}) {
  const updated = page.updated_at ? new Date(page.updated_at) : null;
  return (
    <article className="mx-auto max-w-3xl space-y-8 px-4 py-6">
      <Breadcrumbs
        items={[{ name: page.title, url: page.url }]}
        siteUrl={siteUrl}
      />
      <header className="space-y-2">
        <h1 className="font-display text-3xl font-extrabold md:text-4xl">
          {page.title}
        </h1>
        {updated !== null && !Number.isNaN(updated.getTime()) && (
          <p className="text-sm text-muted">
            Last updated{" "}
            <time dateTime={page.updated_at ?? undefined}>
              {UPDATED.format(updated)}
            </time>
          </p>
        )}
      </header>
      {page.body_html && (
        <div
          className="prose-store"
          dangerouslySetInnerHTML={{ __html: page.body_html }}
        />
      )}
      {page.faqs.length > 0 && (
        <section aria-labelledby="faq">
          <h2 id="faq" className="mb-4 font-display text-2xl font-extrabold">
            Common questions
          </h2>
          <FaqAccordion
            items={page.faqs.map((f) => ({
              question: f.question,
              answer: f.answer_html,
            }))}
          />
        </section>
      )}
    </article>
  );
}
