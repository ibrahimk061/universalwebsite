import { useId } from "react";
import { starFills } from "@/lib/reviews";

const STAR = "M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z";

/** Five stars filled to `value` (e.g. 4.3). Decorative: callers give the number as text. */
export function Stars({ value, className = "size-4" }: { value: number; className?: string }) {
  const id = useId();
  return (
    <span className="inline-flex shrink-0 text-warning" aria-hidden="true">
      {starFills(value).map((fill, i) => (
        <svg key={i} viewBox="0 0 24 24" className={className}>
          <defs>
            <linearGradient id={`${id}-${i}`}>
              <stop offset={fill} stopColor="currentColor" />
              <stop offset={fill} stopColor="currentColor" stopOpacity="0.2" />
            </linearGradient>
          </defs>
          <path d={STAR} fill={`url(#${id}-${i})`} stroke="currentColor" strokeWidth="1.2" strokeLinejoin="round" />
        </svg>
      ))}
    </span>
  );
}

/** "★★★★☆ 4.3 (12 reviews)" linking to the reviews section; nothing without approved reviews. */
export function RatingLine({ rating }: { rating: { average: number; count: number } | null }) {
  if (rating === null || rating.count < 1) return null;
  return (
    <a href="#reviews" className="inline-flex items-center gap-2 text-sm hover:underline">
      <Stars value={rating.average} />
      <span aria-hidden="true">
        <span className="font-semibold">{rating.average.toFixed(1)}</span>{" "}
        <span className="text-muted">
          ({rating.count} {rating.count === 1 ? "review" : "reviews"})
        </span>
      </span>
      <span className="sr-only">
        Rated {rating.average.toFixed(1)} out of 5 from {rating.count} {rating.count === 1 ? "review" : "reviews"}
      </span>
    </a>
  );
}
