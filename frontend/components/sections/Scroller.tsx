"use client";

import { useRef, type ReactNode } from "react";
import { Icon } from "@/components/ui/Icon";

/**
 * Horizontal scroll-snap row with previous/next buttons. No autoplay:
 * visitors move it themselves (WCAG 2.2.2), and touch users can swipe.
 */
export function Scroller({ label, children, itemClass }: { label: string; children: ReactNode[]; itemClass: string }) {
  const ref = useRef<HTMLUListElement>(null);
  const move = (direction: 1 | -1) => {
    const el = ref.current;
    if (el) el.scrollBy({ left: direction * el.clientWidth * 0.9 });
  };

  return (
    <div className="relative" role="region" aria-roledescription="carousel" aria-label={label}>
      <ul ref={ref} className="scroller flex gap-4 overflow-x-auto">
        {children.map((child, i) => (
          <li key={i} className={`shrink-0 ${itemClass}`}>
            {child}
          </li>
        ))}
      </ul>
      {children.length > 1 && (
        <>
          <button
            type="button"
            onClick={() => move(-1)}
            className="absolute left-2 top-1/2 hidden -translate-y-1/2 rounded-full bg-surface/90 p-2 shadow md:block hover:text-primary"
          >
            <Icon name="chevron-left" />
            <span className="sr-only">Previous</span>
          </button>
          <button
            type="button"
            onClick={() => move(1)}
            className="absolute right-2 top-1/2 hidden -translate-y-1/2 rounded-full bg-surface/90 p-2 shadow md:block hover:text-primary"
          >
            <Icon name="chevron-right" />
            <span className="sr-only">Next</span>
          </button>
        </>
      )}
    </div>
  );
}
