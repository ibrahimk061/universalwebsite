import Link from "next/link";
import type { Crumb } from "@/lib/api/types";
import { jsonLd } from "@/lib/json-ld";
import { safeHref } from "@/lib/url";

/** Visible breadcrumb plus matching BreadcrumbList structured data. The last item is the current page. */
export function Breadcrumbs({ items, siteUrl }: { items: Crumb[]; siteUrl: string }) {
  const trail = [{ name: "Home", url: "/" }, ...items];
  const schema = {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    itemListElement: trail.map((crumb, i) => ({
      "@type": "ListItem",
      position: i + 1,
      name: crumb.name,
      item: `${siteUrl}${safeHref(crumb.url) ?? "/"}`,
    })),
  };
  return (
    <nav aria-label="Breadcrumb" className="text-sm text-muted">
      <ol className="flex flex-wrap items-center gap-x-2 gap-y-1">
        {trail.map((crumb, i) => {
          const last = i === trail.length - 1;
          return (
            <li key={`${crumb.url}-${i}`} className="flex items-center gap-2">
              {last ? (
                <span aria-current="page" className="font-semibold text-foreground">
                  {crumb.name}
                </span>
              ) : (
                <>
                  <Link href={safeHref(crumb.url) ?? "/"} prefetch={false} className="hover:text-primary hover:underline">
                    {crumb.name}
                  </Link>
                  <span aria-hidden="true">/</span>
                </>
              )}
            </li>
          );
        })}
      </ol>
      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLd(schema) }} />
    </nav>
  );
}
