import Link from "next/link";
import { Icon } from "@/components/ui/Icon";
import { listingHref, pageWindow, type ListingQuery } from "@/lib/listing";

export function Pagination({ basePath, query, lastPage }: { basePath: string; query: ListingQuery; lastPage: number }) {
  if (lastPage <= 1) return null;
  const current = Math.min(query.page, lastPage);
  const link = "flex min-h-11 min-w-11 items-center justify-center rounded-ctl px-3 font-semibold";
  return (
    <nav aria-label="Pages" className="mt-8 flex justify-center">
      <ul className="flex flex-wrap items-center gap-1">
        {current > 1 && (
          <li>
            <Link href={listingHref(basePath, query, { page: current - 1 })} prefetch={false} className={`${link} hover:bg-primary-soft`}>
              <Icon name="chevron-left" />
              <span className="sr-only">Previous page</span>
            </Link>
          </li>
        )}
        {pageWindow(current, lastPage).map((page, i) =>
          page === null ? (
            <li key={`gap-${i}`} aria-hidden="true" className="px-2 text-muted">
              …
            </li>
          ) : (
            <li key={page}>
              <Link
                href={listingHref(basePath, query, { page })}
                prefetch={false}
                aria-current={page === current ? "page" : undefined}
                className={`${link} ${page === current ? "bg-primary text-on-primary" : "hover:bg-primary-soft"}`}
              >
                {page}
              </Link>
            </li>
          ),
        )}
        {current < lastPage && (
          <li>
            <Link href={listingHref(basePath, query, { page: current + 1 })} prefetch={false} className={`${link} hover:bg-primary-soft`}>
              <Icon name="chevron-right" />
              <span className="sr-only">Next page</span>
            </Link>
          </li>
        )}
      </ul>
    </nav>
  );
}
