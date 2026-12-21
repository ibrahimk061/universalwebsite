import Link from "next/link";
import { Suspense } from "react";
import { Breadcrumbs } from "@/components/catalog/Breadcrumbs";
import { Filters } from "@/components/catalog/Filters";
import { Pagination } from "@/components/catalog/Pagination";
import { ProductGrid } from "@/components/catalog/ProductGrid";
import { FaqAccordion } from "@/components/ui/FaqAccordion";
import { SmartLink } from "@/components/ui/SmartLink";
import { StoreImage } from "@/components/ui/StoreImage";
import type { CategoryDetail } from "@/lib/api/types";
import { Listing } from "@/components/catalog/Listing";
import { parseListing } from "@/lib/listing";
import { safeHref } from "@/lib/url";

/**
 * Category page (D-3 / SEO decision): intro text, products with filters,
 * optional live price table, bottom text and FAQ, all in the server HTML.
 * The page is fully static per category (correct 404/301 on first visit);
 * the default first page of products is in its HTML, and filters, sort and
 * later pages load in the browser (components/catalog/Listing.tsx).
 */
export function CategoryView({
  category,
  siteUrl,
  cardStyle,
}: {
  category: CategoryDetail;
  siteUrl: string;
  cardStyle: string;
}) {
  const defaultQuery = parseListing({}, []);
  // Shown in the static HTML; the client listing takes over and applies any filters in the URL.
  const fallback = (
    <>
      <Filters basePath={category.url} filters={category.filters} query={defaultQuery} total={category.products_meta?.total ?? category.products.length}>
        <div className="mt-2">
          <ProductGrid products={category.products} cardStyle={cardStyle} />
          <Pagination basePath={category.url} query={defaultQuery} lastPage={category.products_meta?.last_page ?? 1} />
        </div>
      </Filters>
    </>
  );

  return (
    <div className="mx-auto max-w-7xl space-y-8 px-4 py-6">
      <Breadcrumbs items={category.breadcrumb} siteUrl={siteUrl} />
      <header className="space-y-3">
        <h1 className="font-display text-3xl font-extrabold md:text-4xl">{category.name}</h1>
        {category.content.intro_html && (
          <div className="prose-store max-w-3xl text-muted" dangerouslySetInnerHTML={{ __html: category.content.intro_html }} />
        )}
      </header>

      {category.children && category.children.length > 0 && (
        <nav aria-label={`${category.name} categories`}>
          <ul className="scroller flex gap-2 overflow-x-auto pb-1">
            {category.children.map((child) => (
              <li key={child.url} className="shrink-0">
                <SmartLink
                  href={child.url}
                  className={`flex min-h-11 items-center gap-2 rounded-full bg-surface py-1 pr-4 font-semibold ring-1 ring-line hover:text-primary hover:ring-primary ${child.image ? "pl-1" : "pl-4"}`}
                >
                  {child.image && (
                    <span className="relative size-9 overflow-hidden rounded-full bg-primary-soft">
                      <StoreImage image={{ ...child.image, width: null, height: null }} sizes="36px" />
                    </span>
                  )}
                  {child.name}
                </SmartLink>
              </li>
            ))}
          </ul>
        </nav>
      )}

      <section aria-label="Products">
        <Suspense fallback={fallback}>
          <Listing
            basePath={category.url}
            categoryPath={category.path}
            filters={category.filters}
            initialProducts={category.products}
            initialMeta={category.products_meta}
            cardStyle={cardStyle}
            listName={`Category: ${category.name}`}
          />
        </Suspense>
      </section>

      {category.content.price_table && category.content.price_table.length > 0 && (
        <section aria-labelledby="price-list">
          <h2 id="price-list" className="mb-4 font-display text-2xl font-extrabold">
            {category.name} price list
          </h2>
          <div className="overflow-x-auto rounded-crd bg-surface ring-1 ring-line">
            <table className="w-full text-left text-sm">
              <thead className="bg-primary-soft">
                <tr>
                  <th scope="col" className="px-4 py-3">Product</th>
                  <th scope="col" className="px-4 py-3">Price</th>
                  <th scope="col" className="px-4 py-3">Availability</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {category.content.price_table.map((row) => (
                  <tr key={row.url}>
                    <td className="px-4 py-3">
                      <Link href={safeHref(row.url) ?? "/"} prefetch={false} className="hover:text-primary hover:underline">
                        {row.name}
                      </Link>
                    </td>
                    <td className="px-4 py-3 font-semibold">{row.price.formatted}</td>
                    <td className={`px-4 py-3 ${row.availability === "in_stock" ? "text-success" : "text-danger"}`}>
                      {row.availability === "in_stock" ? "In stock" : "Out of stock"}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className="mt-2 text-xs text-muted">Prices exclude VAT, which is added at checkout.</p>
        </section>
      )}

      {category.content.bottom_html && (
        <div className="prose-store max-w-3xl" dangerouslySetInnerHTML={{ __html: category.content.bottom_html }} />
      )}

      {category.content.faqs.length > 0 && (
        <section aria-labelledby="faq" className="max-w-3xl">
          <h2 id="faq" className="mb-4 font-display text-2xl font-extrabold">
            Questions about {category.name}
          </h2>
          <FaqAccordion items={category.content.faqs.map((f) => ({ question: f.question, answer: f.answer_html }))} />
        </section>
      )}
    </div>
  );
}
