import type { ReactNode } from "react";
import { ProductCard } from "@/components/product/ProductCard";
import { Stars } from "@/components/product/Stars";
import { Countdown } from "@/components/sections/Countdown";
import { Scroller } from "@/components/sections/Scroller";
import { Tabs } from "@/components/sections/Tabs";
import { FaqAccordion } from "@/components/ui/FaqAccordion";
import { Icon } from "@/components/ui/Icon";
import { SmartLink } from "@/components/ui/SmartLink";
import { ArtDirectedImage, StoreImage } from "@/components/ui/StoreImage";
import type { OfferBanner, ProductCard as Card, Section, SideBanner, Tile } from "@/lib/api/types";
import { videoEmbedUrl } from "@/lib/url";

type Of<T extends Section["type"]> = Extract<Section, { type: T }>;

const VISIBILITY = { all: "", mobile: "md:hidden", desktop: "hidden md:block" } as const;

/** Renders homepage sections in the order staff arranged them (Appearance → Sections). */
export function Sections({ sections, cardStyle }: { sections: Section[]; cardStyle: string }) {
  let firstImage = true;
  return sections.map((section) => {
    // Only the first image-led section above the fold gets a high-priority image (LCP).
    const priority = firstImage && ["hero_slider", "image_banner", "dual_promo", "offer_banners"].includes(section.type);
    if (priority) firstImage = false;
    const content = renderSection(section, { priority, cardStyle });
    if (content === null) return null;
    return (
      <section
        key={section.id}
        aria-labelledby={section.title ? `s-${section.id}` : undefined}
        aria-label={section.title ? undefined : sectionLabel(section.type)}
        className={`mx-auto my-8 max-w-7xl px-4 md:my-12 ${VISIBILITY[section.visible_on] ?? ""}`}
      >
        {section.title && (
          <div className="mb-5 flex items-end justify-between gap-4">
            <h2 id={`s-${section.id}`} className="font-display text-2xl font-extrabold md:text-3xl">
              {section.title}
            </h2>
            {(section.type === "product_grid" || section.type === "deal_countdown") && section.view_all_link && (
              <SmartLink href={section.view_all_link} className="shrink-0 font-semibold text-primary hover:underline">
                View all
              </SmartLink>
            )}
          </div>
        )}
        {content}
      </section>
    );
  });
}

function sectionLabel(type: Section["type"]): string {
  return (
    {
      hero_slider: "Featured",
      image_banner: "Promotion",
      dual_promo: "Promotions",
      offer_banners: "Offers",
      marquee: "Announcements",
      promo_strip: "Offer",
      product_grid: "Products",
      deal_countdown: "Deals ending soon",
      category_showcase: "Shop by category",
      category_tabs: "Products by category",
      brand_showcase: "Our brands",
      service_cards: "Why shop with us",
      testimonials: "Customer reviews",
      product_reviews: "Reviews from verified buyers",
      video: "Video",
      rich_text: "About",
      faq: "Frequently asked questions",
    } as const
  )[type];
}

function renderSection(section: Section, opts: { priority: boolean; cardStyle: string }): ReactNode {
  switch (section.type) {
    case "hero_slider":
      return <Hero section={section} priority={opts.priority} />;
    case "image_banner":
      return section.image ? (
        <SmartLink href={section.link} className={`block overflow-hidden rounded-crd ${section.variant === "full" ? "-mx-4 md:mx-0" : ""}`}>
          <ArtDirectedImage image={section.image} mobileImage={section.mobile_image} priority={opts.priority} className="h-auto w-full" />
        </SmartLink>
      ) : null;
    case "dual_promo":
      return (
        <div className="grid gap-4 md:grid-cols-2">
          {section.tiles.map((tile, i) => (
            <PromoTile key={i} tile={tile} priority={opts.priority && i === 0} sizes="(min-width: 768px) 50vw, 100vw" />
          ))}
        </div>
      );
    case "offer_banners":
      return <Offers section={section} priority={opts.priority} />;
    case "marquee":
      return <Marquee section={section} />;
    case "product_grid":
      return <ProductSection section={section} cardStyle={opts.cardStyle} />;
    case "promo_strip":
      return <PromoStrip section={section} />;
    case "category_tabs":
      return (
        <Tabs
          id={`t-${section.id}`}
          labels={section.tabs.map((tab) => tab.name)}
          panels={section.tabs.map((tab) => (
            <div key={tab.id}>
              <ProductList products={tab.products} carousel={section.variant === "carousel"} label={tab.name} cardStyle={opts.cardStyle} />
              <p className="mt-4 text-center">
                <SmartLink href={tab.url} className="font-semibold text-primary hover:underline">
                  View all {tab.name}
                </SmartLink>
              </p>
            </div>
          ))}
        />
      );
    case "deal_countdown": {
      const deal = (p: (typeof section.products)[number]) => (
        <div className="flex h-full flex-col gap-2">
          {p.price?.sale_ends_at && <Countdown endsAt={p.price.sale_ends_at} />}
          <ProductCard product={p} variant={opts.cardStyle} />
        </div>
      );
      return section.variant === "carousel" ? (
        <Scroller label={section.title ?? "Deals ending soon"} itemClass="w-[46%] sm:w-[31%] lg:w-[23.5%]">
          {section.products.map((p) => (
            <div key={p.id}>{deal(p)}</div>
          ))}
        </Scroller>
      ) : (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:gap-5 lg:grid-cols-4">
          {section.products.map((p) => (
            <li key={p.id}>{deal(p)}</li>
          ))}
        </ul>
      );
    }
    case "category_showcase":
      return <Categories section={section} />;
    case "brand_showcase":
      return <Brands section={section} />;
    case "service_cards":
      return (
        <ul className="grid grid-cols-2 gap-3 md:gap-5 lg:grid-cols-4">
          {section.cards.map((card, i) => (
            <li key={i} className="flex flex-col items-center gap-2 rounded-crd bg-primary-soft p-5 text-center md:flex-row md:text-left">
              <span className="flex size-12 shrink-0 items-center justify-center rounded-full bg-surface text-primary">
                <Icon name={card.icon} className="size-6" />
              </span>
              <span>
                <span className="block font-bold">{card.title}</span>
                {card.text && <span className="block text-sm text-muted">{card.text}</span>}
              </span>
            </li>
          ))}
        </ul>
      );
    case "testimonials":
      return <Testimonials section={section} />;
    case "product_reviews":
      return <ProductReviews section={section} />;
    case "video": {
      const src = videoEmbedUrl(section.url);
      return src === null ? null : (
        <div className="aspect-video overflow-hidden rounded-crd bg-black">
          <iframe
            src={src}
            title={section.title ?? "Video"}
            loading="lazy"
            allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen"
            referrerPolicy="strict-origin-when-cross-origin"
            className="h-full w-full"
          />
        </div>
      );
    }
    case "rich_text":
      // Sanitised by the API (RichText::clean).
      return <div className="prose-store mx-auto max-w-3xl" dangerouslySetInnerHTML={{ __html: section.html }} />;
    case "faq":
      return <FaqAccordion items={section.items} className="mx-auto max-w-3xl" />;
  }
}

function Hero({ section, priority }: { section: Of<"hero_slider">; priority: boolean }) {
  const slides = section.slides.filter((s) => s.image !== null);
  if (slides.length === 0 && section.tiles.length === 0) return null;
  const compact = section.variant === "compact";

  const slideNodes = slides.map((slide, i) => (
    <div key={i} className="relative overflow-hidden rounded-crd bg-primary-soft">
      <SmartLink href={slide.link} className="block" aria-label={slide.link ? (slide.cta_label ?? slide.heading ?? undefined) : undefined}>
        {slide.image && (
          <ArtDirectedImage
            image={slide.image}
            mobileImage={slide.mobile_image}
            sizes={section.tiles.length > 0 ? "(min-width: 1024px) 66vw, 100vw" : "100vw"}
            priority={priority && i === 0}
            className={`w-full object-cover ${compact ? "h-56 md:h-72" : "h-auto"}`}
          />
        )}
      </SmartLink>
      {(slide.heading || slide.text) && (
        <div className="pointer-events-none absolute inset-y-0 left-0 flex max-w-[75%] flex-col justify-center gap-3 p-6 md:p-12">
          {slide.heading && (
            <p className="font-display text-2xl font-extrabold text-foreground drop-shadow-sm md:text-5xl">{slide.heading}</p>
          )}
          {slide.text && <p className="hidden text-lg text-foreground md:block">{slide.text}</p>}
          {slide.cta_label && slide.link && <span className="btn pointer-events-none w-fit">{slide.cta_label}</span>}
        </div>
      )}
    </div>
  ));

  return (
    <div className={`grid gap-4 ${section.tiles.length > 0 ? "lg:grid-cols-3" : ""}`}>
      <div className={section.tiles.length > 0 ? "lg:col-span-2" : ""}>
        {slideNodes.length > 1 ? (
          <Scroller label="Featured offers" itemClass="w-full">
            {slideNodes}
          </Scroller>
        ) : (
          slideNodes
        )}
      </div>
      {section.tiles.length > 0 && (
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-1">
          {section.tiles.map((tile, i) => (
            <PromoTile key={i} tile={tile} sizes="(min-width: 1024px) 33vw, 50vw" fill />
          ))}
        </div>
      )}
    </div>
  );
}

function PromoTile({ tile, sizes, priority = false, fill = false }: { tile: Tile; sizes: string; priority?: boolean; fill?: boolean }) {
  return (
    <SmartLink href={tile.link} className={`group relative block overflow-hidden rounded-crd bg-accent-soft ${fill ? "h-full" : ""}`}>
      {tile.image ? (
        <StoreImage
          image={tile.image}
          sizes={sizes}
          priority={priority}
          className={`w-full transition-transform duration-300 group-hover:scale-[1.02] ${fill ? "h-full object-cover" : "h-auto"}`}
        />
      ) : (
        <span className="block aspect-[2/1]" />
      )}
      {tile.label && (
        <span className="absolute bottom-3 left-3 rounded-full bg-surface/95 px-4 py-1.5 font-bold shadow-sm group-hover:text-primary">
          {tile.label}
        </span>
      )}
    </SmartLink>
  );
}

const OFFER_ROW_COLS: Record<number, string> = { 2: "md:grid-cols-2", 3: "md:grid-cols-3", 4: "sm:grid-cols-2 lg:grid-cols-4" };

function Offers({ section, priority }: { section: Of<"offer_banners">; priority: boolean }) {
  const items = section.items;
  if (section.variant === "feature") {
    // One large banner on the left, two stacked on the right.
    return (
      <ul className="grid gap-4 md:h-[30rem] md:grid-cols-2 md:grid-rows-2">
        {items.map((item, i) => (
          <li key={i} className={i === 0 ? "aspect-[4/3] md:row-span-2 md:aspect-auto" : "aspect-[2/1] md:aspect-auto"}>
            <OfferCard item={item} large={i === 0} priority={priority && i === 0} sizes="(min-width: 768px) 50vw, 100vw" />
          </li>
        ))}
      </ul>
    );
  }
  if (section.variant === "wide-narrow") {
    return (
      <ul className="grid gap-4 md:h-72 md:grid-cols-3">
        {items.map((item, i) => (
          <li key={i} className={i === 0 ? "aspect-[2/1] md:col-span-2 md:aspect-auto" : "aspect-[2/1] md:aspect-auto"}>
            <OfferCard item={item} large={i === 0} priority={priority && i === 0} sizes={i === 0 ? "(min-width: 768px) 66vw, 100vw" : "(min-width: 768px) 33vw, 100vw"} />
          </li>
        ))}
      </ul>
    );
  }
  return (
    <ul className={`grid gap-4 ${OFFER_ROW_COLS[items.length] ?? "md:grid-cols-2"}`}>
      {items.map((item, i) => (
        <li key={i} className={items.length === 2 ? "aspect-[2/1]" : "aspect-[4/3]"}>
          <OfferCard item={item} large={items.length === 2} priority={priority && i === 0} sizes={`(min-width: 768px) ${Math.round(100 / items.length)}vw, 100vw`} />
        </li>
      ))}
    </ul>
  );
}

function OfferCard({ item, large, priority, sizes }: { item: OfferBanner; large: boolean; priority: boolean; sizes: string }) {
  const hasText = Boolean(item.heading || item.text || item.cta_label);
  return (
    <SmartLink href={item.link} className="group relative block size-full overflow-hidden rounded-crd bg-accent-soft">
      {item.image && (
        <StoreImage
          image={{ ...item.image, width: null, height: null }}
          sizes={sizes}
          priority={priority}
          className="transition-transform duration-300 group-hover:scale-[1.03]"
        />
      )}
      {hasText && (
        // Dark scrim behind the words keeps white text readable on any photo.
        <span className="absolute inset-0 flex flex-col justify-end bg-gradient-to-t from-black/80 via-black/40 to-transparent p-5 text-white md:p-6">
          {item.heading && <span className={`block font-display font-extrabold ${large ? "text-2xl md:text-4xl" : "text-xl md:text-2xl"}`}>{item.heading}</span>}
          {item.text && <span className="mt-1 block max-w-md text-sm md:text-base">{item.text}</span>}
          {item.cta_label && (
            <span className="mt-3 inline-flex w-fit items-center gap-1 rounded-ctl bg-surface px-4 py-2 text-sm font-bold text-foreground group-hover:text-primary">
              {item.cta_label} <Icon name="chevron-right" className="size-4" />
            </span>
          )}
        </span>
      )}
    </SmartLink>
  );
}

const reviewDate = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "Asia/Dhaka" });

// Approved reviews from verified buyers (owner decision 2026-12-21), newest first, each linking to its product.
function ProductReviews({ section }: { section: Of<"product_reviews"> }) {
  const card = (r: Of<"product_reviews">["reviews"][number], padded = false) => (
    <article className={`flex h-full flex-col rounded-crd bg-surface py-5 shadow-sm ring-1 ring-line ${padded ? "px-5 md:px-14" : "px-5"}`}>
      <Stars value={r.rating} />
      <span className="sr-only">Rated {r.rating} out of 5.</span>
      {r.title && <h3 className="mt-2 font-bold">{r.title}</h3>}
      <p className="mt-2 line-clamp-5 flex-1 whitespace-pre-line">{r.body}</p>
      <p className="mt-3 text-sm text-muted">
        <span className="font-semibold text-foreground">{r.author}</span>
        {r.verified_buyer && <span className="ml-2 rounded-full bg-success/10 px-2 py-0.5 text-xs font-semibold text-success">Verified buyer</span>}
        <span aria-hidden="true"> · </span>
        <time dateTime={r.created_at}>{reviewDate.format(new Date(r.created_at))}</time>
      </p>
      <SmartLink href={r.product.url} className="mt-4 flex items-center gap-3 border-t border-line pt-4 font-semibold hover:text-primary">
        {r.product.image && (
          <span className="relative size-12 shrink-0 overflow-hidden rounded-ctl bg-primary-soft">
            <StoreImage image={{ ...r.product.image, width: null, height: null }} sizes="48px" />
          </span>
        )}
        <span className="line-clamp-2 text-sm">{r.product.name}</span>
      </SmartLink>
    </article>
  );
  if (section.variant === "carousel") {
    return (
      <Scroller label={section.title ?? "Reviews from verified buyers"} itemClass="w-[85%] sm:w-[48%] lg:w-[32%]">
        {section.reviews.map((r) => (
          <div key={r.id} className="h-full">
            {card(r, true)}
          </div>
        ))}
      </Scroller>
    );
  }
  return (
    <ul className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
      {section.reviews.map((r) => (
        <li key={r.id}>{card(r)}</li>
      ))}
    </ul>
  );
}

// Real customer quotes typed in by staff. No star ratings: those need genuine review data (CLAUDE.md §7).
function Testimonials({ section }: { section: Of<"testimonials"> }) {
  // In the carousel the cards get wider side padding so the previous/next buttons never cover the words.
  const card = (item: Of<"testimonials">["items"][number], padded = false) => (
    <figure className={`h-full rounded-crd bg-surface py-6 shadow-sm ring-1 ring-line ${padded ? "px-6 md:px-14" : "px-6"}`}>
      <QuoteMark className="text-5xl" />
      <blockquote className="text-foreground">{item.quote}</blockquote>
      <figcaption className="mt-4 text-sm">
        <span className="font-bold">{item.name}</span>
        {item.location && <span className="text-muted">, {item.location}</span>}
      </figcaption>
    </figure>
  );
  if (section.variant === "quote") {
    // One large quote per slide, centred; visitors move between them (no autoplay).
    return (
      <div className="rounded-crd bg-primary-soft px-4 py-10 md:px-16 md:py-14">
        <Scroller label={section.title ?? "Customer reviews"} itemClass="w-full">
          {section.items.map((item, i) => (
            <figure key={i} className="mx-auto max-w-3xl px-6 text-center md:px-12">
              <QuoteMark className="text-7xl" />
              <blockquote className="font-display text-xl font-bold leading-relaxed md:text-3xl">{item.quote}</blockquote>
              <figcaption className="mt-5">
                <span className="font-bold">{item.name}</span>
                {item.location && <span className="text-muted">, {item.location}</span>}
              </figcaption>
            </figure>
          ))}
        </Scroller>
      </div>
    );
  }
  if (section.variant === "carousel") {
    return (
      <Scroller label={section.title ?? "Customer reviews"} itemClass="w-[85%] sm:w-[48%] lg:w-[32%]">
        {section.items.map((item, i) => (
          <div key={i} className="h-full">
            {card(item, true)}
          </div>
        ))}
      </Scroller>
    );
  }
  return (
    <ul className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
      {section.items.map((item, i) => (
        <li key={i}>{card(item)}</li>
      ))}
    </ul>
  );
}

function QuoteMark({ className }: { className: string }) {
  return (
    <span aria-hidden="true" className={`block h-[0.5em] font-display font-extrabold leading-none text-primary ${className}`}>
      “
    </span>
  );
}

function Marquee({ section }: { section: Of<"marquee"> }) {
  const items = (copy: boolean) =>
    section.messages.map((message, i) => (
      <li key={`${copy ? "c" : "m"}${i}`} className={`flex items-center gap-8 whitespace-nowrap ${copy ? "marquee-copy" : ""}`} aria-hidden={copy || undefined}>
        <span>{message}</span>
        <span aria-hidden="true" className="text-accent">
          ✦
        </span>
      </li>
    ));
  return (
    <div className="marquee -mx-4 overflow-hidden bg-secondary py-3 font-semibold text-on-secondary md:mx-0 md:rounded-crd">
      <SmartLink href={section.link} className="block">
        <ul className="marquee-track flex w-max gap-8 px-4">
          {items(false)}
          {items(true)}
        </ul>
      </SmartLink>
    </div>
  );
}

function Brands({ section }: { section: Of<"brand_showcase"> }) {
  const strip = section.variant === "strip";
  return (
    <ul
      className={
        strip
          ? "flex flex-wrap items-center justify-center gap-x-8 gap-y-4 md:gap-x-12"
          : "grid grid-cols-3 gap-3 sm:grid-cols-4 md:gap-5 lg:grid-cols-6"
      }
    >
      {section.brands.map((brand) => {
        const logo = brand.logo ? (
          <StoreImage
            image={{ ...brand.logo, width: null, height: null }}
            sizes="160px"
            contain
          />
        ) : null;
        const box = (
          <span
            className={`relative block ${strip ? "h-12 w-28 md:h-14 md:w-36" : "aspect-[3/2] w-full rounded-crd bg-surface ring-1 ring-line"} ${strip ? "" : "p-3"}`}
          >
            <span className="relative block size-full">{logo}</span>
          </span>
        );
        return (
          <li key={brand.id} className={strip ? "" : "min-w-0"}>
            {brand.link ? (
              <SmartLink href={brand.link} className="block opacity-90 transition-opacity hover:opacity-100" aria-label={brand.name}>
                {box}
              </SmartLink>
            ) : (
              box
            )}
          </li>
        );
      })}
    </ul>
  );
}

const TONE = {
  dark: { box: "bg-foreground text-background", scrim: "from-black/75 via-black/35", overlay: "bg-black/65", button: "border-current" },
  primary: { box: "bg-primary text-on-primary", scrim: "from-primary via-primary/50", overlay: "bg-primary/85", button: "border-current" },
  light: {
    box: "bg-primary-soft text-foreground",
    scrim: "from-primary-soft via-primary-soft/60",
    overlay: "bg-primary-soft/90",
    button: "border-primary text-primary",
  },
} as const;

/**
 * Products with an optional promo banner beside them (left on desktop, above on mobile).
 * Variants: grid, carousel, bordered (shared cell borders, centered cards) and panel
 * (the whole block on the theme colour, banner text beside a row of cards).
 */
function ProductSection({ section, cardStyle }: { section: Of<"product_grid">; cardStyle: string }) {
  const banner = section.banner ?? null;
  const label = section.title ?? "Products";
  if (section.variant === "panel") {
    return (
      <div className="grid gap-6 rounded-crd bg-primary p-4 text-on-primary md:p-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,3fr)] lg:items-center">
        {banner && <BannerText banner={banner} tone="primary" />}
        <div className={banner ? "" : "lg:col-span-2"}>
          <Scroller label={label} itemClass="w-[70%] sm:w-[45%] lg:w-[31.5%]">
            {section.products.map((p) => (
              <div key={p.id} className="h-full text-foreground">
                <ProductCard product={p} variant={cardStyle === "centered" ? "soft" : cardStyle} />
              </div>
            ))}
          </Scroller>
        </div>
      </div>
    );
  }
  const list =
    section.variant === "bordered" ? (
      <ul className={`grid grid-cols-2 border-l border-t border-line bg-surface sm:grid-cols-3 ${banner ? "xl:grid-cols-4" : "lg:grid-cols-5"}`}>
        {section.products.map((p) => (
          <li key={p.id} className="border-b border-r border-line p-3 md:p-4">
            <ProductCard product={p} variant="centered" />
          </li>
        ))}
      </ul>
    ) : (
      <ProductList products={section.products} carousel={section.variant === "carousel"} label={label} cardStyle={cardStyle} narrow={banner !== null} />
    );
  if (banner === null) return list;
  return (
    <div className="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,3fr)]">
      <SideBannerCard banner={banner} />
      {list}
    </div>
  );
}

function BannerText({ banner, tone }: { banner: SideBanner; tone: SideBanner["tone"] }) {
  return (
    <div className="relative space-y-3">
      {banner.eyebrow && <p className="text-sm font-semibold uppercase tracking-wide opacity-90">{banner.eyebrow}</p>}
      {banner.heading && <p className="font-display text-2xl font-extrabold leading-tight md:text-3xl">{banner.heading}</p>}
      {banner.text && <p className="opacity-90">{banner.text}</p>}
      {banner.cta_label &&
        (banner.link ? (
          <SmartLink href={banner.link} className={`inline-flex min-h-11 items-center gap-1 rounded-ctl border-2 px-4 text-sm font-bold ${TONE[tone].button} hover:opacity-80`}>
            {banner.cta_label} <Icon name="chevron-right" className="size-4" />
          </SmartLink>
        ) : null)}
    </div>
  );
}

function SideBannerCard({ banner }: { banner: SideBanner }) {
  const tone = TONE[banner.tone] ?? TONE.dark;
  return (
    <div className={`relative flex min-h-72 flex-col overflow-hidden rounded-crd p-6 md:p-8 ${tone.box}`}>
      {banner.image && (
        <>
          <StoreImage image={{ ...banner.image, width: null, height: null }} sizes="(min-width: 1024px) 22rem, 100vw" />
          {/* Scrim from the top keeps the words readable on any photo. */}
          {banner.heading && <span className={`absolute inset-0 bg-gradient-to-b to-transparent ${tone.scrim}`} aria-hidden="true" />}
        </>
      )}
      {(banner.heading || banner.eyebrow || banner.cta_label) && <BannerText banner={banner} tone={banner.tone} />}
      {/* No button: the whole banner is the link. */}
      {!banner.cta_label && banner.link && (
        <SmartLink href={banner.link} className="absolute inset-0">
          <span className="sr-only">{banner.heading || banner.image?.alt || "See the offer"}</span>
        </SmartLink>
      )}
    </div>
  );
}

function PromoStrip({ section }: { section: Of<"promo_strip"> }) {
  const tone = (section.variant in TONE ? section.variant : "dark") as keyof typeof TONE;
  return (
    <div className={`relative overflow-hidden rounded-crd px-6 py-6 md:px-10 ${TONE[tone].box}`}>
      {section.image && (
        <>
          <StoreImage image={{ ...section.image, width: null, height: null }} sizes="(min-width: 1280px) 80rem, 100vw" />
          {/* Even tint over the whole photo: the strip's words sit across its full width. */}
          <span className={`absolute inset-0 ${TONE[tone].overlay}`} aria-hidden="true" />
        </>
      )}
      <div className="relative flex flex-col gap-4 md:flex-row md:items-center md:gap-8">
        {section.highlight && (
          <p className="flex items-center gap-1 font-display font-extrabold leading-none md:border-r md:border-current/30 md:pr-8">
            <span className="text-5xl md:text-6xl">{section.highlight}</span>
            {section.highlight_note && <span className="text-lg uppercase">{section.highlight_note}</span>}
          </p>
        )}
        <div className="flex-1">
          <p className="font-display text-xl font-extrabold uppercase md:text-2xl">{section.heading}</p>
          {section.text && <p className="mt-1 opacity-90">{section.text}</p>}
        </div>
        {section.cta_label && section.link && (
          <SmartLink
            href={section.link}
            className={`inline-flex min-h-11 w-fit shrink-0 items-center gap-1 rounded-ctl border-2 px-5 text-sm font-bold uppercase ${TONE[tone].button} hover:opacity-80`}
          >
            {section.cta_label} <Icon name="chevron-right" className="size-4" />
          </SmartLink>
        )}
      </div>
    </div>
  );
}

function ProductList({
  products,
  carousel,
  label,
  cardStyle,
  narrow = false,
}: {
  products: Card[];
  carousel: boolean;
  label: string;
  cardStyle: string;
  /** Beside a side banner: one column fewer on large screens. */
  narrow?: boolean;
}) {
  return carousel ? (
    <Scroller label={label} itemClass={narrow ? "w-[46%] sm:w-[31%] xl:w-[23.5%]" : "w-[46%] sm:w-[31%] lg:w-[23.5%]"}>
      {products.map((p) => (
        <ProductCard key={p.id} product={p} variant={cardStyle} />
      ))}
    </Scroller>
  ) : (
    <ul className={`grid grid-cols-2 gap-3 sm:grid-cols-3 md:gap-5 ${narrow ? "xl:grid-cols-4" : "lg:grid-cols-4"}`}>
      {products.map((p) => (
        <li key={p.id}>
          <ProductCard product={p} variant={cardStyle} />
        </li>
      ))}
    </ul>
  );
}

function Categories({ section }: { section: Of<"category_showcase"> }) {
  const items = section.categories;
  switch (section.variant) {
    case "cards":
      return (
        <ul className="grid gap-3 sm:grid-cols-2 md:gap-5 lg:grid-cols-4">
          {items.map((category) => (
            <li key={category.id}>
              <SmartLink href={category.url} className="group flex items-center gap-4 rounded-crd bg-surface p-3 shadow-sm ring-1 ring-line hover:ring-primary">
                <CategoryImage category={category} className="size-20 shrink-0 rounded-crd" sizes="80px" />
                <span>
                  <span className="block font-bold group-hover:text-primary">{category.name}</span>
                  <span className="mt-1 inline-flex items-center gap-1 text-sm text-muted">
                    Shop now <Icon name="chevron-right" className="size-4" />
                  </span>
                </span>
              </SmartLink>
            </li>
          ))}
        </ul>
      );
    case "carousel":
      return (
        <Scroller label={section.title ?? "Shop by category"} itemClass="w-[30%] sm:w-[22%] lg:w-[14%]">
          {items.map((category) => (
            <CategoryLink key={category.id} category={category} imageClass="aspect-square rounded-full" sizes="160px" />
          ))}
        </Scroller>
      );
    case "mosaic":
      // First category gets the large tile; with an odd number of smaller tiles the last one is wide so no gap is left. Names sit on a dark gradient so white text stays readable on any photo.
      return (
        <ul className="grid auto-rows-[9rem] grid-cols-2 gap-3 md:auto-rows-[12rem] md:grid-cols-4 md:gap-5">
          {items.map((category, i) => (
            <li key={category.id} className={i === 0 ? "col-span-2 row-span-2" : i === items.length - 1 && items.length % 2 === 0 ? "col-span-2" : ""}>
              <SmartLink href={category.url} className="group relative block h-full overflow-hidden rounded-crd">
                <CategoryImage category={category} className="size-full" sizes={i === 0 ? "(min-width: 768px) 50vw, 100vw" : "(min-width: 768px) 25vw, 50vw"} />
                <span className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/75 to-transparent p-4 pt-10">
                  <span className={`block font-display font-extrabold text-white ${i === 0 ? "text-2xl md:text-3xl" : "text-lg"}`}>{category.name}</span>
                </span>
              </SmartLink>
            </li>
          ))}
        </ul>
      );
    case "tiles":
      return (
        <ul className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
          {items.map((category) => (
            <li key={category.id}>
              <CategoryLink category={category} imageClass="aspect-[4/5] rounded-crd" sizes="(min-width: 1024px) 16vw, 50vw" />
            </li>
          ))}
        </ul>
      );
    default:
      return (
        <ul className="flex flex-wrap justify-center gap-4 md:gap-8">
          {items.map((category) => (
            <li key={category.id} className="w-24 md:w-32">
              <CategoryLink category={category} imageClass="aspect-square rounded-full" sizes="128px" />
            </li>
          ))}
        </ul>
      );
  }
}

type CategoryItem = Of<"category_showcase">["categories"][number];

function CategoryLink({ category, imageClass, sizes }: { category: CategoryItem; imageClass: string; sizes: string }) {
  return (
    <SmartLink href={category.url} className="group flex flex-col items-center gap-2 text-center">
      <CategoryImage category={category} className={`w-full ${imageClass}`} sizes={sizes} />
      <span className="font-semibold group-hover:text-primary">{category.name}</span>
    </SmartLink>
  );
}

function CategoryImage({ category, className, sizes }: { category: CategoryItem; className: string; sizes: string }) {
  return (
    <span className={`relative block overflow-hidden bg-primary-soft ${className}`}>
      {category.image ? (
        <StoreImage
          image={{ ...category.image, width: null, height: null }}
          sizes={sizes}
          className="transition-transform duration-300 group-hover:scale-105"
        />
      ) : (
        <span aria-hidden="true" className="absolute inset-0 flex items-center justify-center font-display text-3xl font-extrabold text-primary">
          {category.name.slice(0, 1)}
        </span>
      )}
    </span>
  );
}
