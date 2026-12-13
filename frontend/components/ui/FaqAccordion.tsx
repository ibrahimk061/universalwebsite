import { Icon } from "@/components/ui/Icon";
import { jsonLd } from "@/lib/json-ld";

/**
 * FAQ accordion with FAQPage structured data. Answers are in the server
 * HTML (crawlable) and <details> works by keyboard without JavaScript.
 * Answer HTML is sanitised by the API (RichText::clean).
 */
export function FaqAccordion({ items, className = "" }: { items: { question: string; answer: string }[]; className?: string }) {
  if (items.length === 0) return null;
  const schema = {
    "@context": "https://schema.org",
    "@type": "FAQPage",
    mainEntity: items.map((item) => ({
      "@type": "Question",
      name: item.question,
      acceptedAnswer: { "@type": "Answer", text: item.answer },
    })),
  };
  return (
    <div className={`divide-y divide-line rounded-crd bg-surface ring-1 ring-line ${className}`}>
      {items.map((item, i) => (
        <details key={i} className="group p-5">
          <summary className="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold">
            {item.question}
            <Icon name="chevron-down" className="size-5 shrink-0 transition-transform group-open:rotate-180" />
          </summary>
          <div className="prose-store mt-3 text-muted" dangerouslySetInnerHTML={{ __html: item.answer }} />
        </details>
      ))}
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLd(schema) }} />
    </div>
  );
}
