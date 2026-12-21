"use client";

import Link from "next/link";
import { useState } from "react";
import { Icon } from "@/components/ui/Icon";
import type { Cart, ProductDetail, ProductVariant } from "@/lib/api/types";
import { track } from "@/lib/tracking/client";
import { decimal, variantItem } from "@/lib/tracking/events";
import { announceCart, call, itemCount } from "@/lib/cart-client";

/**
 * Quantity + "Add to cart" for the chosen variant. Only the variant id and
 * quantity are sent; the server checks stock status, the quantity limit
 * (Business settings) and prices.
 */
export function AddToCart({
  variant,
  product,
  needsChoice,
}: {
  variant: ProductVariant | null;
  product: Pick<ProductDetail, "name" | "brand" | "breadcrumb">;
  needsChoice: string | null;
}) {
  const [quantity, setQuantity] = useState(1);
  const [state, setState] = useState<{ kind: "idle" | "busy" | "added" } | { kind: "error"; message: string }>({ kind: "idle" });
  const max = variant?.max_qty ?? 1;
  const qty = Math.min(quantity, max);
  const orderable = variant !== null && variant.availability === "in_stock";

  const add = async () => {
    if (!variant || !orderable) return;
    setState({ kind: "busy" });
    const result = await call<Cart>("/api/cart/items/", { method: "POST", body: { variant_id: variant.id, quantity: qty } });
    if (result.ok) {
      announceCart(itemCount(result.data.items));
      setState({ kind: "added" });
      // Values from the variant the API just accepted; the cart line holds the same price.
      const item = variantItem(product, variant, qty);
      track("add_to_cart", { currency: variant.price.currency, value: decimal(variant.price.amount * qty), items: [item] });
    } else {
      setState({ kind: "error", message: result.error.fields?.quantity?.[0] ?? result.error.message });
    }
  };

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-3">
        <div className="flex items-center rounded-ctl border border-line bg-surface" role="group" aria-label="Quantity">
          <button
            type="button"
            onClick={() => setQuantity(Math.max(1, qty - 1))}
            disabled={qty <= 1}
            className="flex size-11 items-center justify-center text-xl disabled:opacity-40"
          >
            <span aria-hidden="true">−</span>
            <span className="sr-only">Decrease quantity</span>
          </button>
          <span className="w-10 text-center font-semibold" aria-live="polite">
            {qty}
          </span>
          <button
            type="button"
            onClick={() => setQuantity(Math.min(max, qty + 1))}
            disabled={qty >= max}
            className="flex size-11 items-center justify-center text-xl disabled:opacity-40"
          >
            <span aria-hidden="true">+</span>
            <span className="sr-only">Increase quantity</span>
          </button>
        </div>
        <button type="button" onClick={add} disabled={!orderable || state.kind === "busy"} className="btn flex-1 disabled:cursor-not-allowed disabled:opacity-50 sm:flex-none">
          <Icon name="bag" />
          {state.kind === "busy" ? "Adding…" : "Add to cart"}
        </button>
      </div>
      {variant !== null && qty >= max && <p className="text-sm text-muted">You can order up to {max} of this item.</p>}
      <div aria-live="polite">
        {needsChoice && !variant && <p className="text-sm text-muted">{needsChoice}</p>}
        {state.kind === "added" && (
          <p className="flex flex-wrap items-center gap-3 rounded-ctl bg-primary-soft px-4 py-3 text-sm font-semibold">
            Added to your cart.
            <Link href="/cart/" className="text-primary underline">
              View cart
            </Link>
            <Link href="/checkout/" className="text-primary underline">
              Checkout
            </Link>
          </p>
        )}
        {state.kind === "error" && (
          <p role="alert" className="text-sm font-semibold text-danger">
            {state.message}
          </p>
        )}
      </div>
    </div>
  );
}
