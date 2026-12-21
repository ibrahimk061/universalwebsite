import { MoreReviews } from "@/components/product/MoreReviews";
import { ReviewCard } from "@/components/product/ReviewCard";
import { ReviewForm } from "@/components/product/ReviewForm";
import { Stars } from "@/components/product/Stars";
import type { ReviewPage } from "@/lib/api/types";

/**
 * Product page reviews: star summary, approved reviews (first page server-rendered
 * for crawlers, the rest on demand) and the form for customers whose order arrived.
 */
export function ProductReviews({ product, reviews }: { product: { id: number; slug: string; url: string; name: string }; reviews: ReviewPage | null }) {
  const summary = reviews?.summary;
  const count = summary?.count ?? 0;
  return (
    <section id="reviews" aria-labelledby="reviews-title" className="scroll-mt-24">
      <h2 id="reviews-title" className="mb-4 font-display text-2xl font-extrabold">
        Customer reviews
      </h2>
      <div className="grid gap-8 lg:grid-cols-3">
        <div className="space-y-5">
          {summary && count > 0 && summary.average !== null ? (
            <div className="space-y-3 rounded-crd bg-surface p-5 ring-1 ring-line">
              <p className="flex items-center gap-3">
                <span className="font-display text-4xl font-extrabold">{summary.average.toFixed(1)}</span>
                <span>
                  <Stars value={summary.average} className="size-5" />
                  <span className="block text-sm text-muted">
                    {count} {count === 1 ? "review" : "reviews"}
                  </span>
                </span>
                <span className="sr-only">out of 5</span>
              </p>
              <dl className="space-y-1.5 text-sm">
                {(["5", "4", "3", "2", "1"] as const).map((star) => {
                  const n = summary.distribution[star] ?? 0;
                  return (
                    <div key={star} className="flex items-center gap-2">
                      <dt className="w-14 shrink-0">{star} star</dt>
                      <dd className="flex flex-1 items-center gap-2">
                        <span className="h-2 flex-1 overflow-hidden rounded-full bg-primary-soft" aria-hidden="true">
                          <span className="block h-full rounded-full bg-warning" style={{ width: `${count ? (n / count) * 100 : 0}%` }} />
                        </span>
                        <span className="w-8 text-right text-muted">{n}</span>
                      </dd>
                    </div>
                  );
                })}
              </dl>
            </div>
          ) : (
            <p className="rounded-crd bg-surface p-5 ring-1 ring-line">No reviews yet. Customers who received this product can review it.</p>
          )}
          <ReviewForm productId={product.id} productName={product.name} returnTo={product.url} />
        </div>
        {reviews && reviews.data.length > 0 && (
          <div className="lg:col-span-2">
            <ul className="divide-y divide-line">
              {reviews.data.map((r) => (
                <ReviewCard key={r.id} review={r} />
              ))}
            </ul>
            {reviews.meta.current_page < reviews.meta.last_page && <MoreReviews slug={product.slug} lastPage={reviews.meta.last_page} />}
          </div>
        )}
      </div>
    </section>
  );
}
