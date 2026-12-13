import { Suspense } from "react";
import { BannerGate } from "@/components/layout/BannerGate";
import { SmartLink } from "@/components/ui/SmartLink";
import type { Banner, Menu } from "@/lib/api/types";

/** Thin bar above the header: top-bar banners (announcements) and the Top bar menu. */
export function TopBar({
  menu,
  banners,
}: {
  menu: Menu | undefined;
  banners: Banner[];
}) {
  const items = menu?.items ?? [];
  if (items.length === 0 && banners.length === 0) return null;

  return (
    <div className="bg-primary text-sm text-on-primary">
      <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-6 gap-y-1 px-4 py-1.5">
        <div className="flex flex-1 flex-wrap items-center gap-x-4">
          {banners.map((banner) => (
            <Suspense key={banner.id} fallback={null}>
              <BannerGate pages={banner.pages}>
                <p className="flex items-center gap-2">
                  {banner.text && <span>{banner.text}</span>}
                  {banner.link && (
                    <SmartLink
                      href={banner.link}
                      className="font-bold underline underline-offset-2"
                    >
                      {banner.button_label ?? "Learn more"}
                    </SmartLink>
                  )}
                </p>
              </BannerGate>
            </Suspense>
          ))}
        </div>
        {items.length > 0 && (
          <nav aria-label="Top bar">
            <ul className="flex flex-wrap gap-x-4">
              {items.map((item, i) => (
                <li key={`${item.label}-${i}`}>
                  <SmartLink
                    href={item.url}
                    newTab={item.new_tab}
                    className="hover:underline"
                  >
                    {item.label}
                  </SmartLink>
                </li>
              ))}
            </ul>
          </nav>
        )}
      </div>
    </div>
  );
}
