"use client";

import Link from "next/link";
import { useState } from "react";
import { StoreImage } from "@/components/ui/StoreImage";
import type { Cart, Image, ProductDetail } from "@/lib/api/types";
import { announceCart, call, itemCount } from "@/lib/cart-client";
import { track } from "@/lib/tracking/client";
import { cartItem } from "@/lib/tracking/events";
import { safeHref } from "@/lib/url";

type FbtItem = { key: string; variantId: number | null; name: string; url: string; image: Image | null; price: string; inStock: boolean; current: boolean };

/**
 * "Frequently bought together" (staff-chosen). Items keep their normal
 * prices: there is no extra discount. Only variant ids are sent; the cart
 * prices and checks everything on the server.
 */
export function BoughtTogether({ product }: { product: ProductDetail }) {
  const single = product.variants.length === 1 ? product.variants[0] : null;
  const picks: FbtItem[] = [
    {
      key: "current",
      variantId: single?.id ?? null,
      name: product.name,
      url: product.url,
      image: product.images[0] ?? null,
      price: single?.price.formatted ?? product.price.min.formatted,
      inStock: single?.availability === "in_stock",
      current: true,
    },
    ...(product.frequently_bought_together ?? []).map((p) => ({
      key: String(p.id),
      variantId: p.variant_id,
      name: p.name,
      url: safeHref(p.url) ?? `/${p.slug}/`,
      image: p.image,
      price: p.price.min.formatted,
      inStock: p.availability === "in_stock",
      current: false,
    })),
  ];
  const addable = (p: FbtItem) => p.variantId !== null && p.inStock;
  const [selected, setSelected] = useState<Set<string>>(() => new Set(picks.filter(addable).map((p) => p.key)));
  const [state, setState] = useState<{ kind: "idle" | "busy" | "added" } | { kind: "error"; message: string }>({ kind: "idle" });

  if (picks.length < 2) return null;
  const chosen = picks.filter((p) => addable(p) && selected.has(p.key));

  const toggle = (key: string) =>
    setSelected((prev) => {
      const next = new Set(prev);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });

  const addAll = async () => {
    if (chosen.length === 0) return;
    setState({ kind: "busy" });
    let cart: Cart | null = null;
    for (const p of chosen) {
      const result = await call<Cart>("/api/cart/items/", { method: "POST", body: { variant_id: p.variantId, quantity: 1 } });
      if (!result.ok) {
        setState({ kind: "error", message: `${p.name}: ${result.error.fields?.quantity?.[0] ?? result.error.message}` });
        if (cart) announceCart(itemCount(cart.items));
        return;
      }
      cart = result.data;
    }
    if (cart) {
      announceCart(itemCount(cart.items));
      const ids = new Set(chosen.map((p) => p.variantId));
      const items = cart.items.filter((i) => ids.has(i.variant_id)).map((i) => cartItem(i, 1));
      const currency = cart.totals.total.currency;
      track("add_to_cart", { currency, value: Math.round(items.reduce((sum, i) => sum + i.price, 0) * 100) / 100, items });
    }
    setState({ kind: "added" });
  };

  return (
    <section aria-labelledby="fbt" className="space-y-4 rounded-crd bg-surface p-5 ring-1 ring-line">
      <h2 id="fbt" className="font-display text-2xl font-extrabold">
        Frequently bought together
      </h2>
      <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {picks.map((p) => (
          <li key={p.key} className="flex items-center gap-3 rounded-ctl p-2 ring-1 ring-line">
            <input
              type="checkbox"
              id={`fbt-${p.key}`}
              checked={addable(p) && selected.has(p.key)}
              disabled={!addable(p)}
              onChange={() => toggle(p.key)}
              className="size-5 accent-[var(--color-primary)]"
            />
            <div className="relative size-16 shrink-0 overflow-hidden rounded-ctl bg-primary-soft">
              {p.image && <StoreImage image={{ ...p.image, width: null, height: null }} sizes="64px" />}
            </div>
            <div className="min-w-0 text-sm">
              <label htmlFor={`fbt-${p.key}`} className="line-clamp-2 font-semibold">
                {p.current ? <>This item: {p.name}</> : p.name}
              </label>
              <p className="font-bold">{p.price}</p>
              {!p.inStock ? (
                <p className="text-muted">Out of stock</p>
              ) : p.variantId === null && !p.current ? (
                <Link href={p.url} prefetch={false} className="text-primary underline">
                  Choose options
                </Link>
              ) : p.variantId === null ? (
                <p className="text-muted">Choose options above</p>
              ) : null}
            </div>
          </li>
        ))}
      </ul>
      <div className="flex flex-wrap items-center gap-3">
        <button type="button" onClick={addAll} disabled={chosen.length === 0 || state.kind === "busy"} className="btn disabled:cursor-not-allowed disabled:opacity-50">
          {state.kind === "busy" ? "Adding…" : `Add ${chosen.length} selected to cart`}
        </button>
        <p className="text-sm text-muted">Normal prices. The cart shows the final total.</p>
      </div>
      <div aria-live="polite" className="text-sm">
        {state.kind === "added" && (
          <p className="font-semibold text-success">
            Added. <Link href="/cart/" className="underline">View cart</Link>
          </p>
        )}
        {state.kind === "error" && (
          <p role="alert" className="font-semibold text-danger">
            {state.message}
          </p>
        )}
      </div>
    </section>
  );
}
