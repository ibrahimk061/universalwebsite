import Link from "next/link";
import type { ReactNode } from "react";
import { isExternal, safeHref } from "@/lib/url";

/**
 * A link from Appearance data. Unsafe hrefs render as plain text, site
 * paths use next/link, off-site links open safely.
 */
export function SmartLink({
  href,
  newTab = false,
  className,
  children,
  ...rest
}: {
  href: string | null | undefined;
  newTab?: boolean;
  className?: string;
  children: ReactNode;
  "aria-label"?: string;
}) {
  const safe = safeHref(href);
  if (safe === null) {
    return <span className={className}>{children}</span>;
  }
  const target = newTab ? { target: "_blank", rel: "noopener noreferrer" } : isExternal(safe) ? { rel: "noopener" } : {};
  if (safe.startsWith("/")) {
    return (
      <Link href={safe} className={className} prefetch={false} {...target} {...rest}>
        {children}
      </Link>
    );
  }
  return (
    <a href={safe} className={className} {...target} {...rest}>
      {children}
    </a>
  );
}
