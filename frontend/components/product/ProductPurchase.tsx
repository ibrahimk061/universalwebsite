"use client";

import { useEffect, useState, type ReactNode } from "react";
import { AddToCart } from "@/components/cart/AddToCart";
import { BoughtTogether } from "@/components/product/BoughtTogether";
import { WishlistButton } from "@/components/product/WishlistButton";
import { StoreImage } from "@/components/ui/StoreImage";
import type { ProductDetail } from "@/lib/api/types";
import { track } from "@/lib/tracking/client";
import { productItem, variantItem } from "@/lib/tracking/events";
import { choose, matchVariant, valueState, type Selection } from "@/lib/variants";

const SALE_END = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Asia/Dhaka" });

type Props = Pick<ProductDetail, "id" | "name" | "images" | "attributes" | "variants" | "price" | "vat" | "availability" | "brand" | "breadcrumb" | "frequently_bought_together">;

/**
 * Gallery + variant picker + price. Prices shown are the API's (server
 * revalidates them again at checkout); nothing is calculated here.
 */
export function ProductPurchase({ product, heading }: { product: Props; heading: ReactNode }) {
  const slugs = product.attributes.map((a) => a.slug);
  const [selected, setSelected] = useState<Selection>({});
  const [imageId, setImageId] = useState<number | null>(product.images[0]?.id ?? null);
  const variant = matchVariant(product.variants, slugs, selected);

  // view_item when the page opens and again for each chosen variant.
  useEffect(() => {
    const item = variant ? variantItem(product, variant) : productItem(product, { item_id: `P${product.id}` });
    track("view_item", { currency: product.price.min.currency, value: item.price, items: [item] });
  }, [product, variant]);

  const pick = (attribute: string, value: string) => {
    const next = choose(product.variants, selected, attribute, value);
    setSelected(next);
    const match = matchVariant(product.variants, slugs, next);
    if (match?.image_id) setImageId(match.image_id);
  };

  const active = product.images.find((i) => i.id === imageId) ?? product.images[0] ?? null;
  const price = variant?.price ?? product.price.min;
  const regular = variant ? variant.regular_price : product.price.regular_min;
  const saleEndsAt = variant ? variant.sale_ends_at : product.price.sale_ends_at;
  const range = variant === null && product.price.min.amount !== product.price.max.amount;
  const availability = variant?.availability ?? product.availability;
  const vatRate = Number(product.vat.rate);

  return (
    <div className="grid gap-8 md:grid-cols-2 lg:gap-12">
      <div className="md:sticky md:top-4 md:self-start">
        <div className="relative aspect-square overflow-hidden rounded-crd bg-primary-soft">
          {active ? (
            <StoreImage
              image={{ ...active, width: null, height: null }}
              sizes="(min-width: 768px) 50vw, 100vw"
              priority
              className="object-contain"
            />
          ) : (
            <span className="absolute inset-0 flex items-center justify-center text-muted">No image yet</span>
          )}
        </div>
        {product.images.length > 1 && (
          <ul className="mt-3 grid grid-cols-5 gap-2" aria-label="Product images">
            {product.images.map((image, i) => (
              <li key={image.id}>
                <button
                  type="button"
                  onClick={() => setImageId(image.id)}
                  aria-pressed={image.id === active?.id}
                  className={`relative block aspect-square w-full overflow-hidden rounded-ctl bg-primary-soft ring-2 ${
                    image.id === active?.id ? "ring-primary" : "ring-transparent hover:ring-line"
                  }`}
                >
                  <StoreImage image={{ ...image, width: null, height: null }} sizes="96px" />
                  <span className="sr-only">Show image {i + 1}</span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>

      <div className="space-y-6">
        {heading}

        <div>
          <p className="flex flex-wrap items-baseline gap-x-3">
            <span className="font-display text-3xl font-extrabold text-primary">
              {range && <span className="text-lg font-semibold text-muted">From </span>}
              {price.formatted}
            </span>
            {regular.amount > price.amount && (
              <span className="text-lg text-muted line-through">
                <span className="sr-only">Regular price </span>
                {regular.formatted}
              </span>
            )}
          </p>
          {saleEndsAt && regular.amount > price.amount && (
            <p className="mt-1 text-sm font-semibold text-primary">
              Sale price until <time dateTime={saleEndsAt}>{SALE_END.format(new Date(saleEndsAt))}</time>
            </p>
          )}
          {vatRate > 0 && <p className="mt-1 text-sm text-muted">Price excludes VAT ({product.vat.rate}%), added at checkout.</p>}
        </div>

        {product.attributes.map((attribute) => (
          <fieldset key={attribute.slug}>
            <legend className="mb-2 font-semibold">
              {attribute.name}
              {selected[attribute.slug] && (
                <span className="font-normal text-muted">
                  : {attribute.values.find((v) => v.slug === selected[attribute.slug])?.label}
                </span>
              )}
            </legend>
            <div className="flex flex-wrap gap-2">
              {attribute.values.map((value) => {
                const state = valueState(product.variants, selected, attribute.slug, value.slug);
                const isSelected = selected[attribute.slug] === value.slug;
                return (
                  <button
                    key={value.slug}
                    type="button"
                    aria-pressed={isSelected}
                    disabled={state === "unavailable"}
                    onClick={() => pick(attribute.slug, value.slug)}
                    className={`flex min-h-11 min-w-11 items-center gap-2 rounded-ctl border-2 px-3 py-1.5 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40 ${
                      isSelected ? "border-primary bg-primary-soft text-primary" : "border-line bg-surface hover:border-primary"
                    } ${state === "out_of_stock" ? "line-through decoration-2" : ""}`}
                  >
                    {value.swatch && /^#[0-9a-fA-F]{6}$/.test(value.swatch) && (
                      <span aria-hidden="true" className="size-4 rounded-full ring-1 ring-line" style={{ background: value.swatch }} />
                    )}
                    {value.label}
                    {state === "out_of_stock" && <span className="sr-only"> (out of stock)</span>}
                  </button>
                );
              })}
            </div>
          </fieldset>
        ))}

        <div aria-live="polite" className="space-y-1">
          {product.attributes.length > 0 && variant === null ? (
            <p className="text-muted">Choose {product.attributes.map((a) => a.name.toLowerCase()).join(" and ")} to see availability.</p>
          ) : (
            <p className={`font-semibold ${availability === "in_stock" ? "text-success" : "text-danger"}`}>
              {availability === "in_stock" ? "In stock" : "Out of stock"}
            </p>
          )}
          {variant && <p className="text-sm text-muted">SKU: {variant.sku}</p>}
        </div>

        <AddToCart
          variant={variant}
          product={product}
          needsChoice={product.attributes.length > 0 ? `Choose ${product.attributes.map((a) => a.name.toLowerCase()).join(" and ")} first.` : null}
        />
        <WishlistButton product={product} variant="full" />

        {product.frequently_bought_together && product.frequently_bought_together.length > 0 && (
          <BoughtTogether product={product} items={product.frequently_bought_together} variant={variant} />
        )}
      </div>
    </div>
  );
}
