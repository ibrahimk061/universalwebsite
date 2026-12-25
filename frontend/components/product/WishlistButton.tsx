"use client";

import { usePathname, useRouter } from "next/navigation";
import { useState } from "react";
import type { ProductCard } from "@/lib/api/types";
import { decimal, productItem } from "@/lib/tracking/events";
import { track } from "@/lib/tracking/client";
import { toggleWishlist, useWishlist } from "@/lib/wishlist";

type Props = {
  product: Pick<ProductCard, "id" | "name" | "brand" | "price">;
  /** icon: round button over a product card image; full: button with a label on the product page. */
  variant?: "icon" | "full";
};

/** Heart that saves a product to the signed-in customer's wishlist; guests are sent to sign in. */
export function WishlistButton({ product, variant = "icon" }: Props) {
  const { ids, status } = useWishlist();
  const router = useRouter();
  const pathname = usePathname();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const saved = ids.has(product.id);
  const label = saved ? `Remove ${product.name} from your wishlist` : `Save ${product.name} to your wishlist`;

  const onClick = async () => {
    if (busy) return;
    if (status === "signed_out") {
      router.push(`/login/?next=${encodeURIComponent(pathname)}`);
      return;
    }
    setBusy(true);
    setMessage(null);
    const r = await toggleWishlist(product.id);
    setBusy(false);
    if (r.ok && r.saved) {
      track("add_to_wishlist", { currency: product.price.min.currency, value: decimal(product.price.min), items: [productItem(product)] });
    } else if (!r.ok) {
      if (r.signedOut) router.push(`/login/?next=${encodeURIComponent(pathname)}`);
      else setMessage(r.message);
    }
  };

  const heart = (
    <svg viewBox="0 0 24 24" aria-hidden="true" className={variant === "icon" ? "size-5" : "size-5 shrink-0"} fill={saved ? "currentColor" : "none"} stroke="currentColor" strokeWidth={2}>
      <path strokeLinejoin="round" d="M12 20.5s-7.5-4.6-9.3-9.4C1.5 7.8 3.6 4.5 7 4.5c2 0 3.6 1.1 5 3 1.4-1.9 3-3 5-3 3.4 0 5.5 3.3 4.3 6.6-1.8 4.8-9.3 9.4-9.3 9.4Z" />
    </svg>
  );

  if (variant === "icon") {
    return (
      <button
        type="button"
        onClick={() => void onClick()}
        aria-pressed={saved}
        aria-label={label}
        title={message ?? (saved ? "Saved" : "Save for later")}
        disabled={busy}
        className={`relative z-10 inline-flex size-9 items-center justify-center rounded-full bg-surface/90 shadow-sm ring-1 ring-line transition hover:scale-105 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:opacity-70 ${
          saved ? "text-danger" : "text-foreground"
        }`}
      >
        {heart}
      </button>
    );
  }

  return (
    <div>
      <button
        type="button"
        onClick={() => void onClick()}
        aria-pressed={saved}
        disabled={busy}
        className={`inline-flex items-center gap-2 rounded-ctl px-3 py-2 text-sm font-semibold ring-1 ring-line hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:opacity-70 ${
          saved ? "text-danger" : ""
        }`}
      >
        {heart}
        <span>{saved ? "Saved to wishlist" : "Add to wishlist"}</span>
        <span className="sr-only"> ({product.name})</span>
      </button>
      {message && (
        <p role="alert" className="mt-1 text-sm text-danger">
          {message}
        </p>
      )}
    </div>
  );
}
