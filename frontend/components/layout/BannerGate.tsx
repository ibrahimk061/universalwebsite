"use client";

import { usePathname } from "next/navigation";
import type { ReactNode } from "react";

/** Shows a banner only on the pages it targets (Appearance → Banners → Show on). */
export function BannerGate({ pages, children }: { pages: "all" | "home"; children: ReactNode }) {
  const pathname = usePathname();
  if (pages === "home" && pathname !== "/") return null;
  return <>{children}</>;
}
