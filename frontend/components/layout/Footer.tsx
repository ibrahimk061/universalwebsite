import Link from "next/link";
import type { CSSProperties, ReactNode } from "react";
import { cacheLife } from "next/cache";
import { Icon } from "@/components/ui/Icon";
import { SmartLink } from "@/components/ui/SmartLink";
import { CookieSettingsButton } from "@/components/tracking/Tracking";
import { ArtDirectedImage } from "@/components/ui/StoreImage";
import type { Appearance, Menu, SocialNetwork, Widget } from "@/lib/api/types";
import { safeHref } from "@/lib/url";

const SOCIAL: Record<SocialNetwork, string> = {
  facebook: "Facebook",
  instagram: "Instagram",
  youtube: "YouTube",
  tiktok: "TikTok",
  x: "X",
  linkedin: "LinkedIn",
  pinterest: "Pinterest",
  whatsapp: "WhatsApp",
};

// Network colours for the "filled" social look; white icons keep at least 3:1 contrast on each.
const SOCIAL_FILL: Record<SocialNetwork, string> = {
  facebook: "#1877F2",
  instagram: "#C13584",
  youtube: "#E00000",
  tiktok: "#000000",
  x: "#000000",
  linkedin: "#0A66C2",
  pinterest: "#E60023",
  whatsapp: "#128C7E",
};

// Labels only: no third-party logos are bundled. Staff pick which ones apply.
const PAYMENT_LABELS: Record<string, string> = {
  cod: "Cash on delivery",
  bkash: "bKash",
  nagad: "Nagad",
  rocket: "Rocket",
  visa: "Visa",
  mastercard: "Mastercard",
  amex: "American Express",
  steadfast: "Steadfast",
  pathao: "Pathao",
  carrybee: "Carrybee",
};

async function currentYear(): Promise<number> {
  "use cache";
  cacheLife("days");
  return new Date().getFullYear();
}

const FOOTER_COLOR: Record<string, string> = { light: "", primary: "hdr-primary", dark: "hdr-dark" };

type Column = { kind: "widgets"; items: Widget[] } | { kind: "menu"; menu: Menu };

/**
 * Footer (Appearance → Design → Footer style + colour; content from Widgets + Menus).
 * Styles: columns, brand (logo + first widget area in a wide first column),
 * centered (everything stacked in the middle) and minimal (one centred row).
 * The brand/dark colour reuses the header's token swap so every link stays readable.
 */
export async function Footer({ appearance, storeName }: { appearance: Appearance | null; storeName: string }) {
  const widgets = appearance?.widgets ?? {};
  const menus = appearance?.menus ?? {};
  const style = appearance?.design.footer_style ?? "columns";
  const columns: Column[] = [];
  const pushWidgets = (items: Widget[] | undefined) => items?.length && columns.push({ kind: "widgets", items });
  const pushMenu = (menu: Menu | undefined) => menu?.items.length && columns.push({ kind: "menu", menu });
  // In the brand layout the first widget area sits under the logo instead of in its own column.
  if (style !== "brand") pushWidgets(widgets.footer_1);
  pushMenu(menus.footer_1);
  pushMenu(menus.footer_2);
  pushMenu(menus.footer_3);
  pushWidgets(widgets.footer_2);
  pushWidgets(widgets.footer_3);
  pushWidgets(widgets.footer_4);
  const year = await currentYear();
  const tracking = appearance?.tracking;
  const hasTracking = !!(tracking?.gtm_id || tracking?.ga4_id || tracking?.pixel_id);
  const color = FOOTER_COLOR[appearance?.design.footer_color ?? "light"] ?? "";
  const centered = style === "centered" || style === "minimal";

  const logo = (
    <Link href="/" className="inline-flex items-center" aria-label={`${storeName} home`}>
      {appearance?.design.logo ? (
        <span className="relative block h-10 w-auto [&_img]:h-full [&_img]:w-auto">
          <ArtDirectedImage image={appearance.design.logo} mobileImage={appearance.design.mobile_logo} sizes="200px" />
        </span>
      ) : (
        <span className="font-display text-2xl font-extrabold tracking-tight text-primary">{storeName}</span>
      )}
    </Link>
  );
  const renderColumn = (column: Column, i: number, inline = false) =>
    column.kind === "menu" ? (
      <FooterMenu key={`m${i}`} menu={column.menu} inline={inline} />
    ) : (
      <div key={`w${i}`} className={`space-y-6 ${centered ? "[&_ul]:justify-center" : ""}`}>
        {column.items.map((widget, j) => (
          <FooterWidget key={j} widget={widget} />
        ))}
      </div>
    );

  let body: ReactNode = null;
  if (style === "brand") {
    body = (
      <div
        style={{ "--footer-cols": Math.max(columns.length, 1) } as CSSProperties}
        className="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.5fr)_repeat(var(--footer-cols),minmax(0,1fr))]"
      >
        <div className="space-y-5">
          {logo}
          {widgets.footer_1?.map((widget, j) => (
            <FooterWidget key={j} widget={widget} />
          ))}
        </div>
        {columns.map((c, i) => renderColumn(c, i))}
      </div>
    );
  } else if (style === "centered") {
    body = (
      <div className="mx-auto flex max-w-5xl flex-col items-center gap-8 px-4 py-12 text-center">
        {logo}
        {columns.map((c, i) => renderColumn(c, i, true))}
      </div>
    );
  } else if (columns.length > 0) {
    body = (
      <div
        className={
          style === "minimal"
            ? "mx-auto flex max-w-7xl flex-wrap justify-center gap-x-10 gap-y-6 px-4 py-8 text-center"
            : "mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4"
        }
      >
        {columns.map((c, i) => renderColumn(c, i))}
      </div>
    );
  }

  return (
    // The token copy (.hdr-tokens) must sit on an outer element: swapping on the same element would loop.
    <footer className="hdr-tokens mt-16 border-t border-line">
      <div className={`bg-surface ${color}`}>
        {body}
        <div className="border-t border-line">
          <div
            className={`mx-auto flex max-w-7xl flex-col items-center gap-3 px-4 py-4 text-sm text-muted md:flex-row ${
              centered ? "md:justify-center md:gap-8" : "justify-between"
            }`}
          >
            <p>
              © {year} {storeName}
            </p>
            {hasTracking && <CookieSettingsButton />}
            {widgets.footer_bottom?.map((widget, i) => (
              <FooterWidget key={i} widget={widget} compact />
            ))}
          </div>
        </div>
      </div>
    </footer>
  );
}

function FooterMenu({ menu, inline = false }: { menu: Menu; inline?: boolean }) {
  return (
    <nav aria-label={menu.title ?? "Footer"}>
      {menu.title && <h2 className="mb-3 font-bold">{menu.title}</h2>}
      <ul className={inline ? "flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm" : "space-y-2 text-sm"}>
        {menu.items.map((item, i) => (
          <li key={`${item.label}-${i}`}>
            <SmartLink href={item.url} newTab={item.new_tab} className="text-muted hover:text-primary hover:underline">
              {item.label}
            </SmartLink>
          </li>
        ))}
      </ul>
    </nav>
  );
}

function FooterWidget({ widget, compact = false }: { widget: Widget; compact?: boolean }) {
  const title = widget.data.title && !compact ? <h2 className="mb-3 font-bold">{widget.data.title}</h2> : null;

  switch (widget.type) {
    case "text":
      return widget.data.html ? (
        <section>
          {title}
          {/* Sanitised by the API (RichText::clean). */}
          <div className="prose-store text-sm text-muted" dangerouslySetInnerHTML={{ __html: widget.data.html }} />
        </section>
      ) : null;
    case "links":
      return (
        <nav aria-label={widget.data.title ?? "Links"}>
          {title}
          <ul className={compact ? "flex flex-wrap gap-x-4" : "space-y-2 text-sm"}>
            {widget.data.links.map((link, i) => (
              <li key={`${link.label}-${i}`}>
                <SmartLink href={link.url} className="text-muted hover:text-primary hover:underline">
                  {link.label}
                </SmartLink>
              </li>
            ))}
          </ul>
        </nav>
      );
    case "contact": {
      const { phone, email, address, hours } = widget.data;
      const tel = phone ? safeHref(`tel:${phone.replace(/[\s-]/g, "")}`) : null;
      return (
        <section>
          {title}
          <address className="space-y-2 text-sm not-italic text-muted">
            {phone && (
              <p className="flex gap-2">
                <Icon name="phone" className="size-4 shrink-0 translate-y-0.5" />
                {tel ? (
                  <a href={tel} className="hover:text-primary">
                    {phone}
                  </a>
                ) : (
                  phone
                )}
              </p>
            )}
            {email && (
              <p className="flex gap-2">
                <Icon name="mail" className="size-4 shrink-0 translate-y-0.5" />
                <a href={`mailto:${email}`} className="hover:text-primary">
                  {email}
                </a>
              </p>
            )}
            {address && (
              <p className="flex gap-2">
                <Icon name="pin" className="size-4 shrink-0 translate-y-0.5" />
                <span className="whitespace-pre-line">{address}</span>
              </p>
            )}
            {hours && (
              <p className="flex gap-2">
                <Icon name="clock" className="size-4 shrink-0 translate-y-0.5" />
                {hours}
              </p>
            )}
          </address>
        </section>
      );
    }
    case "social": {
      const links = (Object.keys(SOCIAL) as SocialNetwork[])
        .map((network) => ({ network, href: safeHref(widget.data[network] ?? null) }))
        .filter((l): l is { network: SocialNetwork; href: string } => l.href !== null);
      const filled = widget.data.look === "filled";
      return links.length === 0 ? null : (
        <section>
          {title}
          <ul className="flex flex-wrap gap-2">
            {links.map(({ network, href }) => (
              <li key={network}>
                <a
                  href={href}
                  target="_blank"
                  rel="noopener noreferrer"
                  style={filled ? { backgroundColor: SOCIAL_FILL[network] } : undefined}
                  className={
                    filled
                      ? "flex size-10 items-center justify-center rounded-full text-white transition hover:opacity-85"
                      : "flex size-10 items-center justify-center rounded-full border border-current text-primary hover:bg-primary hover:text-on-primary"
                  }
                >
                  <Icon name={network} />
                  <span className="sr-only">{SOCIAL[network]}</span>
                </a>
              </li>
            ))}
          </ul>
        </section>
      );
    }
    case "payment_icons":
      return widget.data.icons.length === 0 ? null : (
        <section>
          {title}
          <ul className="flex flex-wrap gap-2">
            {widget.data.icons.map((icon) => (
              <li key={icon} className="rounded-ctl border border-current/30 bg-surface px-2.5 py-1 text-xs font-semibold">
                {PAYMENT_LABELS[icon] ?? icon}
              </li>
            ))}
          </ul>
        </section>
      );
    case "app_links": {
      // Text badges, not the stores' artwork: no third-party logos are bundled.
      const stores = [
        { href: safeHref(widget.data.google_play), small: "Get it on", name: "Google Play", icon: "play" },
        { href: safeHref(widget.data.app_store), small: "Download on the", name: "App Store", icon: "smartphone" },
      ].filter((s): s is { href: string; small: string; name: string; icon: string } => s.href !== null);
      return stores.length === 0 ? null : (
        <section>
          {title}
          {widget.data.text && <p className="mb-4 text-sm text-muted">{widget.data.text}</p>}
          <ul className="flex flex-wrap gap-3">
            {stores.map((store) => (
              <li key={store.name}>
                <a
                  href={store.href}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="flex min-h-11 items-center gap-2 rounded-ctl bg-black px-3 py-1.5 text-white ring-1 ring-white/30 transition hover:opacity-85"
                >
                  <Icon name={store.icon} className="size-5 shrink-0" />
                  <span className="flex flex-col leading-tight">
                    <span className="text-[0.625rem] uppercase tracking-wide">{store.small}</span>
                    <span className="text-sm font-semibold">{store.name}</span>
                  </span>
                </a>
              </li>
            ))}
          </ul>
        </section>
      );
    }
  }
}
