import { cacheLife } from "next/cache";
import { Icon } from "@/components/ui/Icon";
import { SmartLink } from "@/components/ui/SmartLink";
import type { Appearance, Menu, SocialNetwork, Widget } from "@/lib/api/types";
import { safeHref } from "@/lib/url";

const SOCIAL: Record<SocialNetwork, string> = {
  facebook: "Facebook",
  instagram: "Instagram",
  youtube: "YouTube",
  tiktok: "TikTok",
  linkedin: "LinkedIn",
  pinterest: "Pinterest",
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

/** Footer: widget areas and footer menus (Appearance → Widgets + Menus). */
export async function Footer({ appearance, storeName }: { appearance: Appearance | null; storeName: string }) {
  const widgets = appearance?.widgets ?? {};
  const menus = appearance?.menus ?? {};
  const columns: ({ kind: "widgets"; items: Widget[] } | { kind: "menu"; menu: Menu })[] = [];
  const pushWidgets = (items: Widget[] | undefined) => items?.length && columns.push({ kind: "widgets", items });
  const pushMenu = (menu: Menu | undefined) => menu?.items.length && columns.push({ kind: "menu", menu });
  pushWidgets(widgets.footer_1);
  pushMenu(menus.footer_1);
  pushMenu(menus.footer_2);
  pushMenu(menus.footer_3);
  pushWidgets(widgets.footer_2);
  pushWidgets(widgets.footer_3);
  pushWidgets(widgets.footer_4);
  const minimal = appearance?.design.footer_style === "minimal";
  const year = await currentYear();

  return (
    <footer className="mt-16 border-t border-line bg-surface">
      {columns.length > 0 && (
        <div
          className={
            minimal
              ? "mx-auto flex max-w-7xl flex-wrap justify-center gap-x-10 gap-y-6 px-4 py-8 text-center"
              : "mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:grid-cols-2 lg:grid-cols-4"
          }
        >
          {columns.map((column, i) =>
            column.kind === "menu" ? (
              <FooterMenu key={`m${i}`} menu={column.menu} />
            ) : (
              <div key={`w${i}`} className="space-y-6">
                {column.items.map((widget, j) => (
                  <FooterWidget key={j} widget={widget} />
                ))}
              </div>
            ),
          )}
        </div>
      )}
      <div className="border-t border-line">
        <div className="mx-auto flex max-w-7xl flex-col items-center justify-between gap-3 px-4 py-4 text-sm text-muted md:flex-row">
          <p>
            © {year} {storeName}
          </p>
          {widgets.footer_bottom?.map((widget, i) => (
            <FooterWidget key={i} widget={widget} compact />
          ))}
        </div>
      </div>
    </footer>
  );
}

function FooterMenu({ menu }: { menu: Menu }) {
  return (
    <nav aria-label={menu.title ?? "Footer"}>
      {menu.title && <h2 className="mb-3 font-bold">{menu.title}</h2>}
      <ul className="space-y-2 text-sm">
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
                  className="flex size-10 items-center justify-center rounded-full bg-primary-soft text-primary hover:bg-primary hover:text-on-primary"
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
              <li key={icon} className="rounded-ctl border border-line bg-background px-2.5 py-1 text-xs font-semibold">
                {PAYMENT_LABELS[icon] ?? icon}
              </li>
            ))}
          </ul>
        </section>
      );
  }
}
