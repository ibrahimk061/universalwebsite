"use client";

import { useState } from "react";
import { secondaryButton } from "@/components/account/FormField";
import { ReviewCard } from "@/components/product/ReviewCard";
import type { ProductReview, ReviewPage } from "@/lib/api/types";

/** "Show more reviews": loads page 2, 3 … through the storefront's cached /api/reviews/. */
export function MoreReviews({ slug, lastPage }: { slug: string; lastPage: number }) {
  const [items, setItems] = useState<ProductReview[]>([]);
  const [page, setPage] = useState(1);
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);

  const more = async () => {
    setBusy(true);
    setFailed(false);
    const res = await fetch(`/api/reviews/?product=${encodeURIComponent(slug)}&page=${page + 1}`).catch(() => null);
    const body = res?.ok ? ((await res.json()) as ReviewPage) : null;
    setBusy(false);
    if (body === null) {
      setFailed(true);
      return;
    }
    setItems((current) => [...current, ...body.data.filter((r) => !current.some((c) => c.id === r.id))]);
    setPage(body.meta.current_page);
  };

  return (
    <>
      {items.length > 0 && (
        <ul className="divide-y divide-line border-t border-line">
          {items.map((r) => (
            <ReviewCard key={r.id} review={r} />
          ))}
        </ul>
      )}
      {failed && (
        <p role="alert" className="py-2 text-sm font-semibold text-danger">
          Couldn’t load more reviews. Please try again.
        </p>
      )}
      {page < lastPage && (
        <button type="button" onClick={() => void more()} disabled={busy} className={`${secondaryButton} mt-2 w-full disabled:opacity-50`}>
          {busy ? "Loading…" : "Show more reviews"}
        </button>
      )}
    </>
  );
}
