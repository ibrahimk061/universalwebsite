import { Breadcrumbs } from "@/components/catalog/Breadcrumbs";
import { ProductPurchase } from "@/components/product/ProductPurchase";
import { ProductReviews } from "@/components/product/ProductReviews";
import { RatingLine } from "@/components/product/Stars";
import { FaqAccordion } from "@/components/ui/FaqAccordion";
import type { ReactNode } from "react";
import { ProductCard } from "@/components/product/ProductCard";
import { Scroller } from "@/components/sections/Scroller";
import { Tabs } from "@/components/sections/Tabs";
import { SmartLink } from "@/components/ui/SmartLink";
import type { ProductDetail, ProductTab, ReviewPage } from "@/lib/api/types";
import { jsonLd } from "@/lib/json-ld";
import { ratingSchema } from "@/lib/reviews";
import { decimalPrice } from "@/lib/seo";

/** Product page body (docs/API_CONTRACT.md GET /products/{slug}). */
export function ProductView({
  product,
  siteUrl,
  reviews,
  cardStyle = "soft",
}: {
  product: ProductDetail;
  siteUrl: string;
  reviews: ReviewPage | null;
  cardStyle?: string;
}) {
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

  // Tabs only for what this product really has (owner request 2026-12-21, FlowTech-style).
  const tabs: { label: string; panel: ReactNode }[] = [];
  const specGroups = (product.specification_groups ?? []).filter((g) => g.rows.length > 0);
  const specList = (rows: { name: string; value: string }[]) => (
    <dl className="divide-y divide-line rounded-crd bg-surface ring-1 ring-line">
      {rows.map((d, i) => (
        <div key={`${d.name}-${i}`} className="grid grid-cols-[minmax(0,1fr)_minmax(0,2fr)] gap-4 px-4 py-3 text-sm">
          <dt className="font-semibold">{d.name}</dt>
          <dd className="text-muted">{d.value}</dd>
        </div>
      ))}
    </dl>
  );
  if (details.length > 0 || specGroups.length > 0 || product.care_instructions) {
    tabs.push({
      label: "Specifications",
      panel: (
        <div className="space-y-6">
          {details.length > 0 && specList(details)}
          {specGroups.map((g, i) => (
            <section key={`${g.title}-${i}`} className="space-y-2">
              {g.title && <h3 className="font-bold">{g.title}</h3>}
              {specList(g.rows)}
            </section>
          ))}
          {product.care_instructions && (
            <div>
              <h3 className="mb-1 font-bold">Care</h3>
              <p className="whitespace-pre-line text-sm text-muted">{product.care_instructions}</p>
            </div>
          )}
        </div>
      ),
    });
  }
  if (product.description_html) {
    tabs.push({ label: "Description", panel: <div className="prose-store" dangerouslySetInnerHTML={{ __html: product.description_html }} /> });
  }
  const policyTab = (label: string, tab: ProductTab | null | undefined) =>
    tab &&
    tabs.push({
      label,
      panel: (
        <div className="space-y-4">
          {/* Sanitised by the API (RichText::clean). */}
          <div className="prose-store" dangerouslySetInnerHTML={{ __html: tab.html }} />
          {tab.page_url && (
            <SmartLink href={tab.page_url} className="inline-block font-semibold text-primary hover:underline">
              Read the full policy
            </SmartLink>
          )}
        </div>
      ),
    });
  policyTab("Shipping & Return", product.tabs?.shipping_return);
  policyTab("Warranty & After Sales Support", product.tabs?.warranty);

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
          id: product.id,
          brand: product.brand,
          breadcrumb: product.breadcrumb,
          frequently_bought_together: product.frequently_bought_together,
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

      {tabs.length > 0 && (
        <section aria-labelledby="product-info" className="max-w-4xl">
          <h2 id="product-info" className="sr-only">
            Product information
          </h2>
          <Tabs id="pinfo" look="segmented" labels={tabs.map((t) => t.label)} panels={tabs.map((t) => t.panel)} />
        </section>
      )}

      {product.content.bottom_html && <div className="prose-store max-w-3xl" dangerouslySetInnerHTML={{ __html: product.content.bottom_html }} />}

      {product.content.faqs.length > 0 && (
        <section aria-labelledby="faq" className="max-w-3xl">
          <h2 id="faq" className="mb-4 font-display text-2xl font-extrabold">
            Questions
          </h2>
          <FaqAccordion items={product.content.faqs.map((f) => ({ question: f.question, answer: f.answer_html }))} />
        </section>
      )}

      {product.upsells && product.upsells.length > 0 && (
        <section aria-labelledby="upsells" className="space-y-4">
          <h2 id="upsells" className="font-display text-2xl font-extrabold">
            You may prefer
          </h2>
          <Scroller label="You may prefer" itemClass="w-[46%] sm:w-[31%] lg:w-[23.5%]">
            {product.upsells.map((p) => (
              <ProductCard key={p.id} product={p} variant={cardStyle} />
            ))}
          </Scroller>
        </section>
      )}

      <ProductReviews product={{ id: product.id, slug: product.slug, url: product.url, name: product.name }} reviews={reviews} />

      {product.related && product.related.length > 0 && (
        <section aria-labelledby="related" className="space-y-4">
          <h2 id="related" className="font-display text-2xl font-extrabold">
            You may also like
          </h2>
          <Scroller label="You may also like" itemClass="w-[46%] sm:w-[31%] lg:w-[23.5%]">
            {product.related.map((p) => (
              <ProductCard key={p.id} product={p} variant={cardStyle} />
            ))}
          </Scroller>
        </section>
      )}

      <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLd(schema) }} />
    </div>
  );
}
