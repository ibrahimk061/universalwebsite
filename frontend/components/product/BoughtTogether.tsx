"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { StoreImage } from "@/components/ui/StoreImage";
import type { Cart, Image, Money, ProductDetail, ProductVariant } from "@/lib/api/types";
import { announceCart, call, itemCount } from "@/lib/cart-client";
import { formatLike } from "@/lib/money";
import { track } from "@/lib/tracking/client";
import { cartItem } from "@/lib/tracking/events";
import { safeHref } from "@/lib/url";

type Thumb = { name: string; image: Image | null; price: Money | null; regular: Money | null };

/**
 * "Frequently bought together" in the buy box (FlowTech layout): this item
 * plus staff-chosen products, joined by "+", with the total and the sale
 * saving. Items keep their normal prices; there is no extra discount. Only
 * variant ids are sent; the server prices the cart again.
 */
export function BoughtTogether({
  product,
  items,
  variant,
}: {
  product: Pick<ProductDetail, "name" | "images" | "attributes">;
  items: NonNullable<ProductDetail["frequently_bought_together"]>;
  variant: ProductVariant | null;
}) {
  const router = useRouter();
  const addable = (p: (typeof items)[number]) => p.variant_id !== null && p.availability === "in_stock";
  const [selected, setSelected] = useState<Record<number, boolean>>(() => Object.fromEntries(items.map((p) => [p.id, addable(p)])));
  const [state, setState] = useState<{ kind: "idle" | "busy" } | { kind: "error"; message: string }>({ kind: "idle" });

  const chosen = items.filter((p) => addable(p) && selected[p.id]);
  const currentReady = variant !== null && variant.availability === "in_stock";
  const sample = variant?.price ?? items[0]?.price.min;
  const total = (variant?.price.amount ?? 0) + chosen.reduce((sum, p) => sum + p.price.min.amount, 0);
  const regularTotal =
    (variant ? Math.max(variant.regular_price.amount, variant.price.amount) : 0) +
    chosen.reduce((sum, p) => sum + Math.max(p.price.regular_min.amount, p.price.min.amount), 0);
  const savings = regularTotal - total;
  const savePct = regularTotal > 0 && savings > 0 ? Math.round((savings / regularTotal) * 100) : 0;

  const addBundle = async () => {
    if (!variant || !currentReady) return;
    setState({ kind: "busy" });
    const ids = [variant.id, ...chosen.map((p) => p.variant_id as number)];
    let cart: Cart | null = null;
    for (const id of ids) {
      const result = await call<Cart>("/api/cart/items/", { method: "POST", body: { variant_id: id, quantity: 1 } });
      if (!result.ok) {
        if (cart) announceCart(itemCount(cart.items));
        setState({ kind: "error", message: result.error.fields?.quantity?.[0] ?? result.error.message });
        return;
      }
      cart = result.data;
    }
    if (cart) {
      announceCart(itemCount(cart.items));
      const added = cart.items.filter((i) => ids.includes(i.variant_id)).map((i) => cartItem(i, 1));
      track("add_to_cart", { currency: cart.totals.total.currency, value: Math.round(added.reduce((s, i) => s + i.price, 0) * 100) / 100, items: added });
    }
    router.push("/cart/");
  };

  const thumb = (t: Thumb, control: React.ReactNode, href?: string) => (
    <div className="flex w-24 flex-col items-center gap-1.5 text-center">
      <div className="relative size-20 overflow-hidden rounded-ctl bg-primary-soft ring-1 ring-line">
        {t.image && <StoreImage image={{ ...t.image, width: null, height: null }} sizes="80px" />}
        <span className="absolute left-1 top-1 z-10">{control}</span>
      </div>
      {href ? (
        <Link href={href} prefetch={false} className="line-clamp-2 text-xs hover:text-primary">
          {t.name}
        </Link>
      ) : (
        <span className="line-clamp-2 text-xs">{t.name}</span>
      )}
      {t.price && (
        <span className="flex flex-wrap items-baseline justify-center gap-1">
          <span className="text-sm font-bold text-primary">{t.price.formatted}</span>
          {t.regular && t.regular.amount > t.price.amount && <span className="text-[11px] text-muted line-through">{t.regular.formatted}</span>}
        </span>
      )}
    </div>
  );

  return (
    <section aria-labelledby="fbt" className="pt-2">
      <h2 id="fbt" className="mb-3 text-lg font-bold">
        Frequently bought together
      </h2>
      <div className="flex flex-col gap-4 rounded-crd p-4 ring-1 ring-line">
        <div className="flex flex-wrap items-start gap-2">
          {thumb(
            {
              name: product.name,
              image: product.images[0] ?? null,
              price: variant?.price ?? null,
              regular: variant?.regular_price ?? null,
            },
            <input type="checkbox" checked disabled aria-label={`${product.name} (this item)`} className="size-4 accent-[var(--color-primary)]" />,
          )}
          {items.map((p) => (
            <div key={p.id} className="flex items-start gap-2">
              <span aria-hidden="true" className="mt-8 text-lg text-muted">
                +
              </span>
              <div className="flex flex-col items-center">
                {thumb(
                  { name: p.name, image: p.image, price: p.price.min, regular: p.price.regular_min },
                  <input
                    type="checkbox"
                    checked={addable(p) && !!selected[p.id]}
                    disabled={!addable(p)}
                    onChange={() => setSelected((s) => ({ ...s, [p.id]: !s[p.id] }))}
                    aria-label={`Add ${p.name}`}
                    className="size-4 accent-[var(--color-primary)]"
                  />,
                  safeHref(p.url) ?? `/${p.slug}/`,
                )}
                {p.availability !== "in_stock" ? (
                  <span className="text-[11px] text-muted">Out of stock</span>
                ) : p.variant_id === null ? (
                  <Link href={safeHref(p.url) ?? `/${p.slug}/`} prefetch={false} className="text-[11px] font-semibold text-primary underline">
                    Choose options
                  </Link>
                ) : null}
              </div>
            </div>
          ))}
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3">
          <div aria-live="polite">
            <p className="text-xs text-muted">Total</p>
            <p className="text-2xl font-bold">{variant && sample ? formatLike(total, sample) : "—"}</p>
            {variant && sample && savings > 0 && (
              <p className="text-xs font-semibold text-success">
                You save {formatLike(savings, sample)} ({savePct}% off)
              </p>
            )}
            {!variant && product.attributes.length > 0 && <p className="text-xs text-muted">Choose options above to see the total.</p>}
          </div>
          <button type="button" onClick={addBundle} disabled={!currentReady || state.kind === "busy"} className="btn disabled:cursor-not-allowed disabled:opacity-50">
            {state.kind === "busy" ? "Adding…" : "Add bundle to cart"}
          </button>
        </div>
        {state.kind === "error" && (
          <p role="alert" className="text-sm font-semibold text-danger">
            {state.message}
          </p>
        )}
      </div>
    </section>
  );
}
