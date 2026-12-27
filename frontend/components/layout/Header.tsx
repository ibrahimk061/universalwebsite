import Link from "next/link";
import type { ReactNode } from "react";
import { CartBadge } from "@/components/cart/CartBadge";
import { DesktopNav } from "@/components/layout/DesktopNav";
import { MobileNav } from "@/components/layout/MobileNav";
import { ThemeToggle } from "@/components/layout/ThemeToggle";
import { SearchBox } from "@/components/search/SearchBox";
import { Icon } from "@/components/ui/Icon";
import { SmartLink } from "@/components/ui/SmartLink";
import { ArtDirectedImage } from "@/components/ui/StoreImage";
import type { Appearance } from "@/lib/api/types";
import { darkModeOf } from "@/lib/theme";

/**
 * Store header (Appearance → Design + Menus). Layouts: classic (logo, search,
 * icons; menu row below), centered-logo, inline (logo, menu and icons on one
 * line). Optional brand/dark colour for the logo row and a sticky header.
 */
export function Header({
  appearance,
  storeName,
}: {
  appearance: Appearance | null;
  storeName: string;
}) {
  const design = appearance?.design;
  const primary = appearance?.menus.primary;
  const menuStyle = primary?.style ?? design?.menu_style ?? "mega";
  const mobileItems = appearance?.menus.mobile?.items ?? primary?.items ?? [];
  const style = design?.header_style ?? "classic";
  const ctas = appearance?.menus.header_cta?.items ?? [];

  const logo = (
    <Link
      href="/"
      className="flex shrink-0 items-center"
      aria-label={`${storeName} home`}
    >
      {design?.logo ? (
        <span className="relative block h-10 w-auto md:h-12 [&_img]:h-full [&_img]:w-auto">
          <ArtDirectedImage
            image={design.logo}
            mobileImage={design.mobile_logo}
            sizes="200px"
            priority
          />
        </span>
      ) : (
        <span className="font-display text-2xl font-extrabold tracking-tight text-primary">
          {storeName}
        </span>
      )}
    </Link>
  );

  // Search keeps the page colours even inside a coloured header row.
  const search = (
    <div className="hdr-reset w-full">
      <SearchBox />
    </div>
  );

  const actions = (
    <div className="flex items-center gap-1">
      {ctas.map((item, i) => (
        <SmartLink
          key={`${item.label}-${i}`}
          href={item.url}
          newTab={item.new_tab}
          className="btn hidden !min-h-10 !py-1.5 text-sm lg:inline-flex"
        >
          {item.label}
        </SmartLink>
      ))}
      {darkModeOf(design) !== "off" && <ThemeToggle />}
      <Link href="/account/" prefetch={false} className="rounded-ctl p-2 hover:bg-primary-soft hover:text-primary">
        <Icon name="user" className="size-6" />
        <span className="sr-only">Your account</span>
      </Link>
      <CartBadge />
    </div>
  );

  const hasMenu = primary !== undefined && primary.items.length > 0 && menuStyle !== "drawer";
  const nav = (inlineNav: boolean) =>
    hasMenu ? (
      <DesktopNav items={primary.items} style={menuStyle === "dropdown" ? "dropdown" : "mega"} label="Main" inline={inlineNav} />
    ) : null;

  let row: ReactNode;
  if (style === "centered-logo") {
    row = (
      <>
        <div className="hidden flex-1 md:block">{search}</div>
        <div className="flex flex-1 justify-center">{logo}</div>
        <div className="flex flex-1 justify-end">{actions}</div>
      </>
    );
  } else if (style === "inline") {
    // Logo, menu and icons on one line; the search box joins them on wide screens only.
    row = (
      <>
        {logo}
        <div className="hidden min-w-0 flex-1 justify-center md:flex">{nav(true)}</div>
        <div className="hidden w-64 shrink-0 xl:block">{search}</div>
        <div className="ml-auto md:ml-0">{actions}</div>
      </>
    );
  } else {
    row = (
      <>
        {logo}
        <div className="hidden flex-1 justify-center md:flex">{search}</div>
        <div className="ml-auto md:ml-0">{actions}</div>
      </>
    );
  }

  return (
    <header className={`hdr-tokens ${design?.header_sticky ? "sticky top-0 z-40 shadow-sm" : ""}`}>
      <div className={`${HEADER_COLOR[design?.header_color ?? "light"] ?? ""} border-b border-line bg-surface`}>
        <div className={`mx-auto flex max-w-7xl items-center gap-3 px-4 py-3 md:gap-6 ${style === "inline" ? "relative" : ""}`}>
          <MobileNav items={mobileItems} storeName={storeName} alwaysVisible={menuStyle === "drawer"} />
          {row}
        </div>
        <div className={`px-4 pb-3 ${style === "inline" ? "xl:hidden" : "md:hidden"}`}>{search}</div>
      </div>
      {style !== "inline" && hasMenu && (
        <div className="hidden border-b border-line bg-surface md:block">
          <div className="mx-auto max-w-7xl px-4 py-1">{nav(false)}</div>
        </div>
      )}
    </header>
  );
}

const HEADER_COLOR: Record<string, string> = { light: "", primary: "hdr-primary", dark: "hdr-dark" };
