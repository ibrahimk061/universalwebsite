"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { CouponBox } from "@/components/cart/CouponBox";
import { Summary } from "@/components/cart/Summary";
import { ProductCard } from "@/components/product/ProductCard";
import { StoreImage } from "@/components/ui/StoreImage";
import type { Cart, CartItem } from "@/lib/api/types";
import { announceCart, call, itemCount } from "@/lib/cart-client";
import { track } from "@/lib/tracking/client";
import { cartItem, cartParams, decimal } from "@/lib/tracking/events";
import { safeHref } from "@/lib/url";

const NOTICE_TEXT: Record<string, string> = {
  price_changed: "The price has changed since you added this.",
  unavailable: "Sorry, this is no longer available. Remove it to continue.",
  quantity_over_limit: "This quantity is over the limit. Lower it to continue.",
};

/** add_to_cart / remove_from_cart for the quantity difference the server accepted. */
function trackChange(before: CartItem, after: Cart): void {
  const now = after.items.find((i) => i.id === before.id)?.quantity ?? 0;
  const diff = now - before.quantity;
  if (diff === 0) return;
  const item = cartItem(before, Math.abs(diff));
  track(diff > 0 ? "add_to_cart" : "remove_from_cart", { currency: before.unit_price.currency, value: decimal(before.unit_price.amount * item.quantity), items: [item] });
}

/** Cart page: lines, quantity changes and server totals. */
export function CartView() {
  const [cart, setCart] = useState<Cart | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState<number | null>(null);

  useEffect(() => {
    call<Cart>("/api/cart/").then((r) => {
      if (!r.ok) return setError(r.error.message);
      setCart(r.data);
      if (r.data.items.length > 0) track("view_cart", cartParams(r.data.totals.total.currency, r.data.items, r.data.totals.total));
    });
  }, []);

  const apply = async (item: CartItem, request: Promise<Awaited<ReturnType<typeof call<Cart>>>>) => {
    setBusy(item.id);
    setError(null);
    const r = await request;
    setBusy(null);
    if (r.ok) {
      setCart(r.data);
      announceCart(itemCount(r.data.items));
      trackChange(item, r.data);
    } else {
      setError(r.error.fields?.quantity?.[0] ?? r.error.message);
    }
  };
  const setQty = (item: CartItem, quantity: number) =>
    apply(item, call<Cart>(`/api/cart/items/${item.id}/`, { method: "PATCH", body: { quantity } }));
  const remove = (item: CartItem) => apply(item, call<Cart>(`/api/cart/items/${item.id}/`, { method: "DELETE" }));

  if (cart === null) {
    return error ? (
      <p role="alert" className="rounded-crd bg-surface p-8 text-center ring-1 ring-line">
        {error}
      </p>
    ) : (
      <div className="h-64 animate-pulse rounded-crd bg-primary-soft" aria-label="Loading your cart" />
    );
  }

  if (cart.items.length === 0) {
    return (
      <div className="rounded-crd bg-surface p-12 text-center ring-1 ring-line">
        <p className="font-display text-xl font-bold">Your cart is empty</p>
        <Link href="/" className="btn mt-6">
          Continue shopping
        </Link>
      </div>
    );
  }

  return (
    <div className="grid gap-8 lg:grid-cols-3">
      <ul className="divide-y divide-line rounded-crd bg-surface ring-1 ring-line lg:col-span-2">
        {cart.items.map((item) => (
          <li key={item.id} className="flex gap-4 p-4" aria-busy={busy === item.id}>
            <div className="relative size-20 shrink-0 overflow-hidden rounded-ctl bg-primary-soft sm:size-24">
              {item.image && <StoreImage image={{ ...item.image, width: null, height: null }} sizes="96px" />}
            </div>
            <div className="min-w-0 flex-1 space-y-1">
              <Link href={safeHref(item.product_url) ?? "/"} prefetch={false} className="font-semibold hover:text-primary">
                {item.product_name}
              </Link>
              {item.variant_label && <p className="text-sm text-muted">{item.variant_label}</p>}
              <p className="text-sm">
                {item.unit_price.formatted} <span className="text-muted">each</span>
              </p>
              {item.notices.map((n) => (
                <p key={n} className={`text-sm font-semibold ${n === "price_changed" ? "text-warning" : "text-danger"}`}>
                  {NOTICE_TEXT[n] ?? n}
                </p>
              ))}
              <div className="flex flex-wrap items-center gap-3 pt-1">
                <label className="sr-only" htmlFor={`qty-${item.id}`}>
                  Quantity for {item.product_name}
                </label>
                <select
                  id={`qty-${item.id}`}
                  value={item.quantity}
                  disabled={busy !== null}
                  onChange={(e) => setQty(item, Number(e.target.value))}
                  className="h-10 rounded-ctl border border-line bg-background px-2"
                >
                  {Array.from({ length: Math.max(item.max_qty, item.quantity) }, (_, i) => i + 1).map((n) => (
                    <option key={n} value={n} disabled={n > item.max_qty}>
                      {n}
                    </option>
                  ))}
                </select>
                <button type="button" onClick={() => remove(item)} disabled={busy !== null} className="text-sm font-semibold text-danger hover:underline">
                  Remove
                </button>
              </div>
            </div>
            <p className="shrink-0 font-bold">{item.line_total.formatted}</p>
          </li>
        ))}
      </ul>
      <aside className="h-fit space-y-5 rounded-crd bg-surface p-5 ring-1 ring-line">
        <h2 className="font-display text-xl font-extrabold">Order summary</h2>
        <CouponBox cart={cart} onChange={setCart} />
        <Summary totals={cart.totals} />
        {error && (
          <p role="alert" className="text-sm font-semibold text-danger">
            {error}
          </p>
        )}
        {cart.valid_for_checkout ? (
          <Link href="/checkout/" className="btn w-full">
            Checkout
          </Link>
        ) : (
          <p className="text-sm font-semibold text-danger">Fix the items marked above to continue.</p>
        )}
        <p className="text-xs text-muted">Prices exclude VAT, which is shown above. Delivery is charged by your area.</p>
      </aside>
      {cart.cross_sells && cart.cross_sells.length > 0 && (
        <section aria-labelledby="cross-sells" className="space-y-4 lg:col-span-3">
          <h2 id="cross-sells" className="font-display text-2xl font-extrabold">
            You may also need
          </h2>
          <ul className="grid grid-cols-2 gap-4 sm:grid-cols-4">
            {cart.cross_sells.map((p) => (
              <li key={p.id}>
                <ProductCard product={p} />
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}
