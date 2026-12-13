import Link from "next/link";
import { DesktopNav } from "@/components/layout/DesktopNav";
import { MobileNav } from "@/components/layout/MobileNav";
import { Icon } from "@/components/ui/Icon";
import { SmartLink } from "@/components/ui/SmartLink";
import { ArtDirectedImage } from "@/components/ui/StoreImage";
import type { Appearance } from "@/lib/api/types";

/** Store header: logo, search, account/cart and the primary menu (Appearance → Design + Menus). */
export function Header({ appearance, storeName }: { appearance: Appearance | null; storeName: string }) {
  const design = appearance?.design;
  const primary = appearance?.menus.primary;
  const menuStyle = primary?.style ?? design?.menu_style ?? "mega";
  const mobileItems = appearance?.menus.mobile?.items ?? primary?.items ?? [];
  const centered = design?.header_style === "centered-logo";
  const ctas = appearance?.menus.header_cta?.items ?? [];

  const logo = (
    <Link href="/" className="flex shrink-0 items-center" aria-label={`${storeName} home`}>
      {design?.logo ? (
        <span className="relative block h-10 w-auto md:h-12 [&_img]:h-full [&_img]:w-auto">
          <ArtDirectedImage image={design.logo} mobileImage={design.mobile_logo} sizes="200px" priority />
        </span>
      ) : (
        <span className="font-display text-2xl font-extrabold tracking-tight text-primary">{storeName}</span>
      )}
    </Link>
  );

  const search = (
    <form action="/search/" method="get" role="search" className="relative w-full max-w-xl">
      <label htmlFor="site-search" className="sr-only">
        Search products
      </label>
      <input
        id="site-search"
        name="q"
        type="search"
        minLength={2}
        placeholder="Search products"
        className="h-11 w-full rounded-ctl border border-line bg-surface pl-4 pr-11 text-base placeholder:text-muted"
      />
      <button type="submit" className="absolute right-1 top-1 rounded-ctl p-2 text-muted hover:text-primary">
        <Icon name="search" />
        <span className="sr-only">Search</span>
      </button>
    </form>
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
      <Link href="/cart/" prefetch={false} className="rounded-ctl p-2 hover:bg-primary-soft hover:text-primary">
        <Icon name="bag" className="size-6" />
        <span className="sr-only">Cart</span>
      </Link>
    </div>
  );

  return (
    <header className="border-b border-line bg-surface">
      <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3 md:gap-6">
        <MobileNav items={mobileItems} storeName={storeName} alwaysVisible={menuStyle === "drawer"} />
        {centered ? (
          <>
            <div className="hidden flex-1 md:block">{search}</div>
            <div className="flex flex-1 justify-center">{logo}</div>
            <div className="flex flex-1 justify-end">{actions}</div>
          </>
        ) : (
          <>
            {logo}
            <div className="hidden flex-1 justify-center md:flex">{search}</div>
            <div className="ml-auto md:ml-0">{actions}</div>
          </>
        )}
      </div>
      <div className="px-4 pb-3 md:hidden">{search}</div>
      {primary !== undefined && primary.items.length > 0 && menuStyle !== "drawer" && (
        <div className="hidden border-t border-line md:block">
          <div className="mx-auto max-w-7xl px-4 py-1">
            <DesktopNav items={primary.items} style={menuStyle === "dropdown" ? "dropdown" : "mega"} label="Main" />
          </div>
        </div>
      )}
    </header>
  );
}
