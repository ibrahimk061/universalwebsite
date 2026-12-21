import { Stars } from "@/components/product/Stars";
import type { ProductReview } from "@/lib/api/types";

const dhaka = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "Asia/Dhaka" });

export function ReviewCard({ review }: { review: ProductReview }) {
  return (
    <li className="space-y-2 py-5">
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
        <Stars value={review.rating} />
        <span className="sr-only">Rated {review.rating} out of 5.</span>
        {review.title && <h3 className="font-bold">{review.title}</h3>}
      </div>
      <p className="whitespace-pre-line">{review.body}</p>
      <p className="text-sm text-muted">
        {review.author}
        {review.verified_buyer && <span className="ml-2 rounded-full bg-success/10 px-2 py-0.5 text-xs font-semibold text-success">Verified buyer</span>}
        <span aria-hidden="true"> · </span>
        <time dateTime={review.created_at}>{dhaka.format(new Date(review.created_at))}</time>
      </p>
    </li>
  );
}
