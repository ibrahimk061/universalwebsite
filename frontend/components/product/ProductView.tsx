import { Breadcrumbs } from "@/components/catalog/Breadcrumbs";
import { ProductPurchase } from "@/components/product/ProductPurchase";
import { ProductReviews } from "@/components/product/ProductReviews";
import { RatingLine } from "@/components/product/Stars";
import { FaqAccordion } from "@/components/ui/FaqAccordion";
import type { ProductDetail, ReviewPage } from "@/lib/api/types";
import { jsonLd } from "@/lib/json-ld";
import { ratingSchema } from "@/lib/reviews";
import { decimalPrice } from "@/lib/seo";

/** Product page body (docs/API_CONTRACT.md GET /products/{slug}). */
export function ProductView({ product, siteUrl, reviews }: { product: ProductDetail; siteUrl: string; reviews: ReviewPage | null }) {
  const url = `${siteUrl}${product.url}`;
  // Structured data mirrors what the page shows. Ratings come only from approved reviews (CLAUDE.md §7).
  const schema = {
    "@context": "https://schema.org",
    "@type": "Product",
    name: product.name,
    url,
    image: product.images.map((i) => i.url),
    description: product.short_description ?? undefined,
    sku: product.variants.length === 1 ? product.variants[0].sku : undefined,
    brand: product.brand ? { "@type": "Brand", name: product.brand.name } : undefined,
    offers: product.variants.map((v) => ({
      "@type": "Offer",
      sku: v.sku,
      url,
      price: decimalPrice(v.price.amount),
      priceCurrency: v.price.currency,
      // Only a real scheduled end (owner decision 2026-12-20: scheduled sales).
      priceValidUntil: v.sale_ends_at ? v.sale_ends_at.slice(0, 10) : undefined,
      availability: v.availability === "in_stock" ? "https://schema.org/InStock" : "https://schema.org/OutOfStock",
      priceSpecification: {
        "@type": "UnitPriceSpecification",
        price: decimalPrice(v.price.amount),
        priceCurrency: v.price.currency,
        valueAddedTaxIncluded: product.vat.included_in_price,
      },
    })),
    ...ratingSchema(product.rating, reviews?.data ?? []),
  };

  const heading = (
    <header className="space-y-2">
      {product.brand && <p className="text-sm font-semibold uppercase tracking-wide text-muted">{product.brand.name}</p>}
      <h1 className="font-display text-3xl font-extrabold leading-tight md:text-4xl">{product.name}</h1>
      <RatingLine rating={product.rating} />
      {product.short_description && <p className="text-lg text-muted">{product.short_description}</p>}
      {product.key_features.length > 0 && (
        <ul className="list-disc space-y-1 pl-5 pt-2">
          {product.key_features.map((feature, i) => (
            <li key={i}>{feature}</li>
          ))}
        </ul>
      )}
    </header>
  );

  const details = [
    product.age_guidance ? { name: "Age guidance", value: product.age_guidance } : null,
    ...product.specifications,
  ].filter((d): d is { name: string; value: string } => d !== null);

  return (
    <div className="mx-auto max-w-7xl space-y-10 px-4 py-6">
      <Breadcrumbs items={product.breadcrumb} siteUrl={siteUrl} />
      <ProductPurchase
        // Only what the picker needs crosses to the browser.
        product={{
          name: product.name,
          images: product.images,
          attributes: product.attributes,
          variants: product.variants,
          price: product.price,
          vat: product.vat,
          availability: product.availability,
        }}
        heading={heading}
      />

      {product.content.intro_html && <div className="prose-store max-w-3xl" dangerouslySetInnerHTML={{ __html: product.content.intro_html }} />}

      {product.bundle_items && product.bundle_items.length > 0 && (
        <section aria-labelledby="in-the-box">
          <h2 id="in-the-box" className="mb-3 font-display text-2xl font-extrabold">
            What’s in the set
          </h2>
          <ul className="list-disc space-y-1 pl-5">
            {product.bundle_items.map((item, i) => (
              <li key={i}>
                {item.quantity} × {item.product_name}
                {item.variant_label && <span className="text-muted"> ({item.variant_label})</span>}
              </li>
            ))}
          </ul>
        </section>
      )}

      <div className="grid gap-10 lg:grid-cols-3">
        {product.description_html && (
          <section aria-labelledby="description" className="lg:col-span-2">
            <h2 id="description" className="mb-3 font-display text-2xl font-extrabold">
              Description
            </h2>
            <div className="prose-store" dangerouslySetInnerHTML={{ __html: product.description_html }} />
          </section>
        )}
        {(details.length > 0 || product.care_instructions) && (
          <section aria-labelledby="details" className="space-y-6">
            <h2 id="details" className="font-display text-2xl font-extrabold">
              Details
            </h2>
            {details.length > 0 && (
              <dl className="divide-y divide-line rounded-crd bg-surface ring-1 ring-line">
                {details.map((d) => (
                  <div key={d.name} className="grid grid-cols-2 gap-4 px-4 py-3 text-sm">
                    <dt className="font-semibold">{d.name}</dt>
                    <dd className="text-muted">{d.value}</dd>
                  </div>
                ))}
              </dl>
            )}
            {product.care_instructions && (
              <div>
                <h3 className="mb-1 font-bold">Care</h3>
                <p className="whitespace-pre-line text-sm text-muted">{product.care_instructions}</p>
              </div>
            )}
          </section>
        )}
      </div>

      {product.content.bottom_html && <div className="prose-store max-w-3xl" dangerouslySetInnerHTML={{ __html: product.content.bottom_html }} />}

      {product.content.faqs.length > 0 && (
        <section aria-labelledby="faq" className="max-w-3xl">
          <h2 id="faq" className="mb-4 font-display text-2xl font-extrabold">
            Questions
          </h2>
          <FaqAccordion items={product.content.faqs.map((f) => ({ question: f.question, answer: f.answer_html }))} />
        </section>
      )}

      <ProductReviews product={{ id: product.id, slug: product.slug, url: product.url, name: product.name }} reviews={reviews} />

      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLd(schema) }} />
    </div>
  );
}
