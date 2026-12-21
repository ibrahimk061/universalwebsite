"use client";

import { useEffect, useRef, type ReactNode } from "react";

/**
 * Collapsible filter panel. Closed in the server HTML (so phones don't start
 * with a long list), opened on large screens where it sits in the sidebar.
 */
export function FilterPanel({ open, className, children }: { open: boolean; className: string; children: ReactNode }) {
  const ref = useRef<HTMLDetailsElement>(null);
  useEffect(() => {
    if (ref.current && window.matchMedia("(min-width: 1024px)").matches) ref.current.open = true;
  }, []);
  return (
    <details ref={ref} open={open} className={className}>
      {children}
    </details>
  );
}
