"use client";

import { usePathname } from "next/navigation";
import { useEffect, useRef } from "react";
import { Icon } from "@/components/ui/Icon";
import { SmartLink } from "@/components/ui/SmartLink";
import { StoreImage } from "@/components/ui/StoreImage";
import type { Banner } from "@/lib/api/types";
import { shouldShowBanner } from "@/lib/banner-frequency";

const KEY = (id: string) => `banner-seen:${id}`;

/** Never interrupt a purchase with a marketing popup. */
const QUIET_PATHS = /^\/(cart|checkout|order)(\/|$)/;

function readSeen(id: string): { session: boolean; lastSeenAt: number | null } {
  try {
    const stored = Number(window.localStorage.getItem(KEY(id)));
    return {
      session: window.sessionStorage.getItem(KEY(id)) === "1",
      lastSeenAt: Number.isFinite(stored) && stored > 0 ? stored : null,
    };
  } catch {
    // Storage blocked (private mode): treat as seen so the popup never nags.
    return { session: true, lastSeenAt: Date.now() };
  }
}

function markSeen(id: string): void {
  try {
    window.localStorage.setItem(KEY(id), String(Date.now()));
    window.sessionStorage.setItem(KEY(id), "1");
  } catch {
    // Ignore: storage blocked.
  }
}

/**
 * Popup banners (Appearance → Banners). At most one opens per page view,
 * after the first scroll/tap/key (at least two seconds after load), respecting each banner's frequency. A native
 * modal <dialog> handles focus and Escape.
 */
export function PopupBanners({ banners }: { banners: Banner[] }) {
  const pathname = usePathname();
  const refs = useRef(new Map<string, HTMLDialogElement>());
  const candidates = QUIET_PATHS.test(pathname) ? [] : banners.filter((b) => b.pages === "all" || pathname === "/");

  useEffect(() => {
    // Open only after the visitor's first scroll, tap or key press (and no sooner than two
    // seconds): the browser stops measuring LCP at the first interaction, so the popup
    // image never counts as the page's largest paint (pre-launch speed review).
    const events = ["scroll", "pointerdown", "keydown"] as const;
    let timer = 0;
    const open = () => {
      const banner = candidates.find((b) => shouldShowBanner(b.frequency, readSeen(b.id), Date.now()));
      const dialog = banner ? refs.current.get(banner.id) : undefined;
      if (banner && dialog && !dialog.open && document.querySelector("dialog[open]") === null) {
        dialog.showModal();
        markSeen(banner.id);
      }
    };
    const onInteract = () => {
      events.forEach((e) => window.removeEventListener(e, onInteract));
      timer = window.setTimeout(open, Math.max(0, 2000 - performance.now()));
    };
    events.forEach((e) => window.addEventListener(e, onInteract, { passive: true, once: true }));
    return () => {
      events.forEach((e) => window.removeEventListener(e, onInteract));
      window.clearTimeout(timer);
    };
    // Re-run per page: candidates only change with the path.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [pathname]);

  return candidates.map((banner) => (
    <dialog
      key={banner.id}
      ref={(node) => {
        if (node) refs.current.set(banner.id, node);
        else refs.current.delete(banner.id);
      }}
      aria-label={banner.text ?? banner.image?.alt ?? "Offer"}
      className="m-auto w-[min(32rem,92vw)] overflow-hidden rounded-crd bg-surface p-0 text-foreground shadow-2xl backdrop:bg-black/50"
      onClick={(event) => {
        if (event.target === event.currentTarget) event.currentTarget.close();
      }}
    >
      <form method="dialog" className="absolute right-2 top-2 z-10">
        <button type="submit" className="rounded-full bg-surface/90 p-2 shadow hover:text-primary">
          <Icon name="close" />
          <span className="sr-only">Close</span>
        </button>
      </form>
      {banner.image && (
        <SmartLink href={banner.link} className="relative block aspect-[4/3] w-full">
          <StoreImage image={banner.image} sizes="(min-width: 640px) 32rem, 92vw" className="h-full w-full object-cover" />
        </SmartLink>
      )}
      {(banner.text || banner.button_label) && (
        <div className="space-y-4 p-6 text-center">
          {banner.text && <p className="font-display text-xl font-bold">{banner.text}</p>}
          {banner.link && banner.button_label && (
            <SmartLink href={banner.link} className="btn">
              {banner.button_label}
            </SmartLink>
          )}
        </div>
      )}
    </dialog>
  ));
}
