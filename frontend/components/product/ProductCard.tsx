import Link from "next/link";
import { Stars } from "@/components/product/Stars";
import { WishlistButton } from "@/components/product/WishlistButton";
import { StoreImage } from "@/components/ui/StoreImage";
import type { ProductCard as Card } from "@/lib/api/types";
import { safeHref } from "@/lib/url";

/**
 * Product card (Appearance → Design → Product card style: soft | compact | centered).
 * Prices are VAT-exclusive (D-12); availability is the staff-set stock
 * status (D-1/D-2), never a count.
 */
export function ProductCard({ product, variant = "soft", priority = false }: { product: Card; variant?: string; priority?: boolean }) {
  const href = safeHref(product.url) ?? `/${product.slug}/`;
  const { min, max, regular_min, on_sale } = product.price;
  const range = min.amount !== max.amount;
  const outOfStock = product.availability === "out_of_stock";
  const compact = variant === "compact";
  const centered = variant === "centered";
  const off = product.price.discount_percent ?? 0;
  const rating = product.rating && product.rating.count > 0 ? product.rating : null;

  return (
    <article
      className={`group relative flex h-full flex-col overflow-hidden ${
        centered
          ? "text-center"
          : compact
            ? "rounded-ctl border border-line bg-surface"
            : "rounded-crd bg-surface shadow-sm ring-1 ring-line transition-shadow hover:shadow-md"
      }`}
    >
      <div className={`relative aspect-square bg-primary-soft ${centered ? "overflow-hidden rounded-crd" : ""}`}>
        {product.image ? (
          <StoreImage
            image={{ ...product.image, width: null, height: null }}
            sizes="(min-width: 1280px) 18rem, (min-width: 768px) 25vw, 50vw"
            priority={priority}
            className={`object-cover transition-transform duration-300 group-hover:scale-[1.03] ${outOfStock ? "opacity-60" : ""}`}
          />
        ) : (
          <span className="absolute inset-0 flex items-center justify-center text-sm text-muted">No image yet</span>
        )}
        <div className="absolute left-2 top-2 flex flex-col gap-1">
          {on_sale && !outOfStock && (
            <span className="rounded-full bg-danger px-2.5 py-0.5 text-xs font-bold text-white">
              {off > 0 ? (
                <>
                  {range && "Up to "}
                  {off}% off
                </>
              ) : (
                "Sale"
              )}
            </span>
          )}
          {outOfStock && (
            <span className="rounded-full bg-foreground px-2.5 py-0.5 text-xs font-bold text-surface">Out of stock</span>
          )}
        </div>
        <div className="absolute right-2 top-2">
          <WishlistButton product={product} />
        </div>
      </div>
      <div className={`flex flex-1 flex-col gap-1 ${centered ? "items-center px-2 pt-3" : compact ? "p-2.5" : "p-4"}`}>
        {product.brand && <p className="text-xs font-semibold uppercase tracking-wide text-muted">{product.brand.name}</p>}
        <h3 className={`line-clamp-2 font-semibold leading-snug ${compact ? "text-sm" : ""}`}>
          {/* The whole card is clickable through this link's ::after. */}
          <Link href={href} prefetch={false} className="after:absolute after:inset-0 hover:text-primary">
            {product.name}
          </Link>
        </h3>
        {rating && (
          <p className="flex items-center gap-1.5 text-xs text-muted">
            <Stars value={rating.average} className="size-3.5" />
            <span aria-hidden="true">({rating.count})</span>
            <span className="sr-only">
              Rated {rating.average.toFixed(1)} out of 5 from {rating.count} {rating.count === 1 ? "review" : "reviews"}
            </span>
          </p>
        )}
        <p className={`mt-auto flex flex-wrap items-baseline gap-x-2 pt-1 ${centered ? "justify-center" : ""}`}>
          <span className="font-bold text-primary">
            {range && <span className="text-sm font-semibold text-muted">From </span>}
            {min.formatted}
          </span>
          {on_sale && regular_min.amount > min.amount && (
            <span className="text-sm text-muted line-through">
              <span className="sr-only">Regular price </span>
              {regular_min.formatted}
            </span>
          )}
        </p>
      </div>
    </article>
  );
}
