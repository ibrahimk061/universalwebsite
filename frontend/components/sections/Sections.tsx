import type { ReactNode } from "react";
import { ProductCard } from "@/components/product/ProductCard";
import { Scroller } from "@/components/sections/Scroller";
import { FaqAccordion } from "@/components/ui/FaqAccordion";
import { Icon } from "@/components/ui/Icon";
import { SmartLink } from "@/components/ui/SmartLink";
import { ArtDirectedImage, StoreImage } from "@/components/ui/StoreImage";
import type { Section, Tile } from "@/lib/api/types";
import { videoEmbedUrl } from "@/lib/url";

type Of<T extends Section["type"]> = Extract<Section, { type: T }>;

const VISIBILITY = { all: "", mobile: "md:hidden", desktop: "hidden md:block" } as const;

/** Renders homepage sections in the order staff arranged them (Appearance → Sections). */
export function Sections({ sections, cardStyle }: { sections: Section[]; cardStyle: string }) {
  let firstImage = true;
  return sections.map((section) => {
    // Only the first image-led section above the fold gets a high-priority image (LCP).
    const priority = firstImage && ["hero_slider", "image_banner", "dual_promo"].includes(section.type);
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
            {section.type === "product_grid" && section.view_all_link && (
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
      marquee: "Announcements",
      product_grid: "Products",
      category_showcase: "Shop by category",
      brand_showcase: "Our brands",
      service_cards: "Why shop with us",
      testimonials: "Customer reviews",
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
    case "marquee":
      return <Marquee section={section} />;
    case "product_grid":
      return section.variant === "carousel" ? (
        <Scroller label={section.title ?? "Products"} itemClass="w-[46%] sm:w-[31%] lg:w-[23.5%]">
          {section.products.map((p) => (
            <ProductCard key={p.id} product={p} variant={opts.cardStyle} />
          ))}
        </Scroller>
      ) : (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:gap-5 lg:grid-cols-4">
          {section.products.map((p) => (
            <li key={p.id}>
              <ProductCard product={p} variant={opts.cardStyle} />
            </li>
          ))}
        </ul>
      );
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

function Categories({ section }: { section: Of<"category_showcase"> }) {
  const circles = section.variant === "circles";
  return (
    <ul className={circles ? "flex flex-wrap justify-center gap-4 md:gap-8" : "grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6"}>
      {section.categories.map((category) => (
        <li key={category.id} className={circles ? "w-24 md:w-32" : ""}>
          <SmartLink href={category.url} className="group flex flex-col items-center gap-2 text-center">
            <span
              className={`relative block w-full overflow-hidden bg-primary-soft ${circles ? "aspect-square rounded-full" : "aspect-[4/5] rounded-crd"}`}
            >
              {category.image ? (
                <StoreImage
                  image={{ ...category.image, width: null, height: null }}
                  sizes={circles ? "128px" : "(min-width: 1024px) 16vw, 50vw"}
                  className="transition-transform duration-300 group-hover:scale-105"
                />
              ) : (
                <span className="absolute inset-0 flex items-center justify-center font-display text-3xl font-extrabold text-primary">
                  {category.name.slice(0, 1)}
                </span>
              )}
            </span>
            <span className="font-semibold group-hover:text-primary">{category.name}</span>
          </SmartLink>
        </li>
      ))}
    </ul>
  );
}
