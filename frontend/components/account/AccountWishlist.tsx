"use client";

import Link from "next/link";
import { useEffect, useId, useState } from "react";
import { StoreImage } from "@/components/ui/StoreImage";
import type { ProductCard } from "@/lib/api/types";
import { call } from "@/lib/cart-client";
import { safeHref } from "@/lib/url";
import { forgetWishlistItem } from "@/lib/wishlist";

/** Account → Wishlist: saved products, newest first, with remove. */
export function AccountWishlist() {
  const titleId = useId();
  const [items, setItems] = useState<ProductCard[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    call<ProductCard[]>("/api/me/wishlist/").then((r) => {
      if (r.ok) setItems(r.data);
      else setError(r.error.message);
    });
  }, []);

  const remove = async (product: ProductCard) => {
    setError(null);
    const r = await call<number[]>(`/api/me/wishlist/${product.id}/`, { method: "DELETE" });
    if (r.ok) {
      setItems((list) => (list ?? []).filter((p) => p.id !== product.id));
      forgetWishlistItem(product.id, r.data);
    } else {
      setError(r.error.message);
    }
  };

  return (
    <section aria-labelledby={titleId} className="space-y-4">
      <h2 id={titleId} className="font-display text-2xl font-extrabold">
        Your wishlist
      </h2>
      {error && (
        <p role="alert" className="text-sm text-danger">
          {error}
        </p>
      )}
      {items === null ? (
        !error && <div className="h-24 animate-pulse rounded-crd bg-primary-soft" aria-label="Loading your wishlist" />
      ) : items.length === 0 ? (
        <p className="rounded-crd bg-surface p-6 ring-1 ring-line">
          Nothing saved yet. Tap the heart on any product to keep it here for later.
        </p>
      ) : (
        <ul className="divide-y divide-line overflow-hidden rounded-crd bg-surface ring-1 ring-line">
          {items.map((p) => {
            const href = safeHref(p.url) ?? `/${p.slug}/`;
            const outOfStock = p.availability === "out_of_stock";
            return (
              <li key={p.id} className="flex items-center gap-4 p-3">
                <div className="relative size-16 shrink-0 overflow-hidden rounded-ctl bg-primary-soft">
                  {p.image && <StoreImage image={{ ...p.image, width: null, height: null }} sizes="4rem" className="object-cover" />}
                </div>
                <div className="min-w-0 flex-1">
                  <Link href={href} prefetch={false} className="line-clamp-2 font-semibold hover:text-primary">
                    {p.name}
                  </Link>
                  <p className="text-sm">
                    <span className="font-semibold text-primary">
                      {p.price.min.amount !== p.price.max.amount && "From "}
                      {p.price.min.formatted}
                    </span>
                    {outOfStock && <span className="ml-2 text-muted">Out of stock</span>}
                  </p>
                </div>
                <button type="button" onClick={() => void remove(p)} className="shrink-0 text-sm font-semibold text-muted underline hover:text-danger">
                  Remove<span className="sr-only"> {p.name}</span>
                </button>
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}
