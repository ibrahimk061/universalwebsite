import type { ProductReview } from "@/lib/api/types";

/** How full each of the five stars is (0–1) for an average such as 4.3. */
export function starFills(average: number): number[] {
  const clamped = Math.min(5, Math.max(0, average));
  return [0, 1, 2, 3, 4].map((i) => Math.min(1, Math.max(0, clamped - i)));
}

/** Rules mirrored from Laravel (StoreReviewRequest); the server still decides. */
export function reviewProblems(input: { rating: number; title: string; body: string }): Partial<Record<"rating" | "title" | "body", string>> {
  const problems: Partial<Record<"rating" | "title" | "body", string>> = {};
  if (!Number.isInteger(input.rating) || input.rating < 1 || input.rating > 5) problems.rating = "Choose from 1 to 5 stars.";
  if (input.title.trim().length > 100) problems.title = "Keep the title to 100 characters or fewer.";
  const body = input.body.trim();
  if (body.length < 10) problems.body = "Write at least 10 characters.";
  else if (body.length > 2000) problems.body = "Keep the review to 2000 characters or fewer.";
  return problems;
}

/**
 * schema.org rating for the Product JSON-LD. Only approved, genuine reviews
 * reach the API, and nothing is emitted without them (CLAUDE.md §7).
 */
export function ratingSchema(rating: { average: number; count: number } | null, reviews: ProductReview[]) {
  if (rating === null || rating.count < 1) return {};
  return {
    aggregateRating: { "@type": "AggregateRating", ratingValue: rating.average, reviewCount: rating.count, bestRating: 5, worstRating: 1 },
    review: reviews.length
      ? reviews.map((r) => ({
          "@type": "Review",
          author: { "@type": "Person", name: r.author },
          datePublished: r.created_at.slice(0, 10),
          name: r.title ?? undefined,
          reviewBody: r.body,
          reviewRating: { "@type": "Rating", ratingValue: r.rating, bestRating: 5, worstRating: 1 },
        }))
      : undefined,
  };
}
