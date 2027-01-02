# Theme System and Appearance Admin

**Status:** Proposed (owner requirement 2026-12-13). Requires approval.
**Why:** the platform is no longer BUBELLE-only. It is a **universal e-commerce platform**
that can run stores in different industries. The store owner picks a theme, and the
storefront's colours, fonts, header, menus and homepage sections follow that theme.
Mishtuki (formerly BUBELLE) is the first store and uses the **Baby** theme.

**Tenancy (owner decision D-13, 2026-12-13): one codebase, one store per deployment.**
Each website (BUBELLE, an electronics shop, …) is its own deployment with its own
database, admin, domain and active theme. Multi-store tenancy in one install stays a non-goal.

---

## 1. Themes

| Theme | Industry | Example defaults (proposal; final look comes from design work) |
|---|---|---|
| `baby` | Baby, mother & kids (BUBELLE) | soft pastels, rounded corners, friendly sans font |
| `electronics` | Electronics | **Built (Phase 2A):** cobalt `#1D4ED8` + amber accent on cool grey, Inter, small radius, compact cards by default, mega menu. Original palette by Claude; passes WCAG AA (tested for every theme) |
| `clothing` | Fashion & clothing | **Built (Phase 2A):** stone `#292524` + rust, sand accent on off-white, Lora headings + Inter body, square corners, centred logo, minimal footer |
| `books` | Books | **Built (Phase 2A):** oxblood `#7A2E2E` + slate on paper `#FBF7F0`, Merriweather headings + Lora body, compact cards, dropdown menu |
| `gadgets` | Gadgets & accessories | **Built (Phase 2A):** violet `#6D28D9` + teal, yellow accent, Poppins, rounded soft cards, mega menu |
| `organic-food` | Organic food & grocery | **Built (Phase 2A):** leaf green `#2F6B3A` + earth brown, honey accent on pale sage, Nunito, compact cards, dropdown menu |
| `cosmetics` | Cosmetics, beauty & personal care | **Built (2026-12-21, owner request):** berry `#8E3B5B` + plum, blush accent on warm `#FFF8F6`, Lora headings + Poppins body, rounded corners, centred logo, centred product cards, mega menu, brand footer. Product data via attribute sets (shade, skin type, volume, ingredients); claims such as "dermatologist tested", "halal", "cruelty-free" or "organic" only from real supplier/certificate data |

### 1.1 What a theme is

A theme is a **code package in Git**, not something uploaded through admin
(uploaded code would be a security risk).

**As built (P1-8a):** the manifest and default design live in the backend at
`backend/resources/themes/<theme-id>/theme.json` (read by `ThemeRegistry`; the folder name
must equal `id`). The storefront package `frontend/themes/<theme-id>/` (P1-9) holds only
components/overrides and uses the same id; colours, fonts and styles come from `GET /appearance`.
The Baby theme palette (rose `#B83E70`, denim `#3E6F98`, blush background) is an original
design by Claude because no reference sites were supplied (owner, 2026-12-13); every default
pair passes WCAG AA, which a test enforces.

Planned storefront package layout:

```text
theme.json            manifest (see below)
tokens.ts             default design tokens (colours, fonts, radius, shadows, spacing)
preset.json           default homepage sections, menus and widgets for a fresh store
overrides/            optional theme-specific component variants
preview.png           thumbnail for the Themes page
```

`theme.json`:

```json
{
  "id": "baby",
  "name": "Baby & Kids",
  "version": "1.0.0",
  "industries": ["baby", "kids", "mother"],
  "header_styles": ["classic", "centered-logo", "inline"],
  "menu_styles": ["dropdown", "mega", "drawer"],
  "product_card_styles": ["soft", "compact", "centered"],
  "footer_styles": ["columns", "minimal", "brand", "centered"],
  "section_variants": { "hero-slider-promo": ["default", "compact"], "category-showcase": ["circles", "tiles"] },
  "fonts": ["Nunito", "Hind Siliguri"],
  "default_tokens": "tokens.ts",
  "preset": "preset.json"
}
```

### 1.2 How themes share code

All themes use **one shared component library** (`frontend/components/`) built on design
tokens (CSS variables + Tailwind). A theme changes:

1. **Tokens** — colours, fonts, radius, shadows (the Design page edits these).
2. **Variants** — which header, menu, card, footer and section variant is used.
3. **Preset** — default sections, menus and widgets when the theme is first applied.
4. **Overrides** — only where a theme genuinely needs a different component.

This keeps six themes maintainable: a bug fix in the shared cart or product page fixes it
in every theme. Checkout, cart, account and product-page logic are **never** theme-specific;
only their styling is.

### 1.3 Switching themes

- Switching never deletes products, orders, pages or menus.
- The owner chooses: **keep my current sections/menus** (only look changes) or **apply the
  theme's preset** (replaces homepage sections, menu locations' styles and widgets; the old
  layout is saved as a backup that can be restored).
- Section types a theme does not support are kept but hidden, with a warning on the Sections page.

---

## 2. Appearance admin (Filament)

Navigation group **Appearance**, matching the owner's reference screenshots:

| Page | Purpose |
|---|---|
| **Overview** | Site health (missing logo, empty menus, sections with no content, missing SEO on home), active theme, quick actions, "View site". |
| **Themes** | Grid of installed themes with preview, industry, active badge; Activate (with keep/apply-preset choice); Preview before activating. |
| **Design** | Colours (primary, secondary, accent, background, surface, text, success/warning/danger) with contrast check against WCAG AA; fonts (curated list incl. Bengali-capable fonts); logo, mobile logo, favicon; corner radius; button style; header style; footer style; product card style. |
| **Customise** | Custom CSS (Owner only, size-limited). Site verification codes. Tracking IDs (GTM, GA4, Meta Pixel, Conversions API) are under **Integrations → Marketing & tracking**; see `docs/TRACKING.md`. Arbitrary custom JS is **not allowed** (D-14 default, owner may change). |
| **Menus** | Menu locations: Top bar, Primary navigation, Header CTA buttons, Footer columns, Mobile menu. Each location: active toggle, menu style (dropdown / mega / drawer, from theme). Items: category (optionally auto-include its children), page, product, blog post, custom link. Drag to reorder, drop on an item to nest, max 3 levels. |
| **Widgets** | Blocks for footer and sidebar areas: text/rich text, link list, contact info, social links, payment/delivery icons, newsletter, app badges. |
| **Sections** | Homepage builder: "Add a section" library, layout list with reorder (drag + arrows), enable/disable toggle, edit, duplicate, delete (with confirmation), variant badge (e.g. *compact*), search, "View site", schedule (start/end), device visibility. |
| **Banners** | Popup and promo banners: image (desktop/mobile), link, schedule, pages to show on, frequency cap (e.g. once per visitor per day), close button. |

### 2.0 Header options (Design page)

- **Header layout** (`header_style`, from the theme's list): `classic` (logo, search, icons; menu row below), `centered-logo` (search, logo, icons; menu row below), `inline` (logo, menu and icons on one row; the search box joins the row from 1280px wide, below it otherwise).
- **Header colour** (`header_color`): `light`, `primary` or `dark` (secondary colour). Only the logo row is coloured; the storefront swaps the colour tokens inside it (`.hdr-primary`/`.hdr-dark` in `globals.css`) and resets them for the search box, menu panels and the mobile menu (`.hdr-reset`). Both coloured options rely on the white-text contrast that Design already checks.
- **Footer builder**: content comes from Widgets (`footer_1`…`footer_4`, `footer_bottom`) and Menus (`footer_1`…`footer_3`); Design picks the **footer style** (`columns`, `brand` = logo + first widget area in a wide first column, `centered`, `minimal`) and **footer colour** (`footer_color`: `light`, `primary`, `dark`, same token swap as the header, on an inner wrapper so the token copy on `<footer>` never loops).
- **Dark mode** (`dark_mode`: `switch` | `auto` | `off`): no second palette per theme. `lib/theme.ts` derives dark tokens from the theme colours (near-black neutrals with a faint primary tint; brand colours lightened until they read at 4.5:1 on the dark surface; `on-*` colours re-picked) and writes them as `:root.dark{...}`. The header sun/moon button toggles the `dark` class and stores `store-theme` in localStorage; a head script applies it before paint (in `auto` it falls back to `prefers-color-scheme`). Components must keep using tokens (no `bg-white` etc.) so dark mode keeps working.
- **Sticky header** (`header_sticky`): the header stays at the top while scrolling; the top bar scrolls away. A theme preset keeps this choice.
- The **top bar** comes from the Top bar menu plus "Top promo bar" banners (Appearance → Menus / Banners).

### 2.1 Section library (initial; built in P1-8c, see API_CONTRACT §2 `GET /sections` for what shipped)

From the reference screenshot plus the blueprint §5.1:

| Section type | Content source |
|---|---|
| Hero banner | image(s), heading, text, CTA |
| Hero + promo (split) | hero image + 1–2 promo tiles |
| Hero slider + promo | slides + promo tiles |
| Full-width banner / Image banner | image, link |
| Dual promo banners | two images + links |
| Marquee text | short scrolling messages (respects reduced-motion) |
| Featured products | manual / category / featured / latest / best-selling, limit |
| New arrival | latest products, limit |
| Today's best deal | selected sale products; countdown only if a real sale end time exists |
| Deal countdown (built) | products whose sale has a real end date, soonest first, each with an "Ends in" countdown; never shown without a real end (no fake urgency) |
| Offer banners (built) | 2 to 4 image banners with optional heading, text and button; layouts: equal row, feature (one large + two stacked), wide + narrow |
| Category showcase (built) | selected categories with images; styles `circles`, `tiles`, `cards`, `carousel`, `mosaic` (first category large, names on a dark gradient) |
| Brand logos (built) | selected brands' logos as a strip or grid, optional link each; inactive or logo-less brands hidden |
| Products by category, tabs (built) | 2 to 6 categories, one tab each with its newest products (4 to 12), grid or slider; all panels server-rendered; empty or hidden categories dropped |
| Offer section | offer cards linking to sale/offer pages |
| Service cards | icon + title + text (e.g. delivery, returns, support) |
| Testimonials (built) | **genuine** customer quotes entered by staff, never generated; styles: cards grid, carousel, large quote slider; no star ratings |
| Newsletter signup | form (rate-limited) |
| Video / embed | YouTube/Vimeo URL only (allow-listed hosts), lazy-loaded |
| SEO rich text | sanitised rich text (same allow-list as category content) |
| Accordion / FAQ | question/answer list; FAQ type also emits FAQPage JSON-LD |

Each type has a **settings schema** (validated in Laravel), one or more **variants** per
theme, and a fallback that renders nothing if content is empty.

### 2.2 Draft, preview, publish (built in P1-8a)

Appearance changes (Design, Menus, Widgets, Sections, Banners) are saved as **draft**.
"Preview" opens the storefront with a signed preview token showing the draft. "Publish"
copies draft → live, records who published, and triggers storefront cache revalidation.
The last 10 published versions are kept for rollback.

As built: one `draft` row in `appearance_versions`; Publish creates a `published` row (newest =
live, cached); Restore re-publishes an older version and resets the draft to it; applying a
theme preset first saves a `backup` row (last 5 kept). Permissions: `appearance.manage` edits
the draft (Content Editor, Manager, Owner), `appearance.publish` publishes and restores
(Manager, Owner), `appearance.code` edits Customise (Owner). The preview link is
`{STOREFRONT_URL}/api/preview/?token=…`. If
`STOREFRONT_REVALIDATE_URL` and `STOREFRONT_SECRET` are set, Publish calls it
(best effort, 3 s timeout).

Storefront side (built in P1-9a):
- `GET /api/preview/?token=…` asks Laravel to verify the token (`/appearance?preview=`), then
  turns on Next.js draft mode for that browser and redirects to `/` (fixed target, no open
  redirect). In draft mode every cached read re-runs and sends `X-Storefront-Preview: 1` +
  `X-Storefront-Secret`, so Laravel returns the draft; other visitors keep the cached live
  version. A yellow bar with "Exit preview" (`POST /api/preview/exit/`) is shown.
- `POST /api/revalidate/` (header `X-Revalidate-Secret`, body `{"tags":["appearance"]}`)
  drops the cached appearance/sections at once; unknown tags are ignored. Set
  `STOREFRONT_REVALIDATE_URL` to `https://<shop>/api/revalidate/` (with the trailing slash:
  store URLs end in `/`, and other paths are redirected).
- `STOREFRONT_SECRET` must be the same value on both sides and at least 32 characters; when it
  is missing, preview and revalidation are off and published changes appear within a minute
  (the storefront re-reads `/appearance` and `/sections` every minute).
- Design tokens become CSS variables in a server-rendered `<style>` in `<head>` (`lib/theme.ts`;
  no flash of the wrong theme). Only `#RRGGBB` colours and known options are used. The seven
  admin fonts are self-hosted with `next/font`; each only declares a CSS variable and the
  browser downloads font files only for the fonts the theme uses.

---

## 3. Industry-specific product data

Different industries need different product fields (books: author, publisher, ISBN,
language; organic food: weight, origin, expiry/best-before; electronics: warranty, specs;
cosmetics: shade, skin type, volume, ingredients, expiry/PAO).
These use the existing **reusable attributes** (`docs/ERD.md`) grouped into
**attribute sets** per category, e.g. a "Book" set with Author, Publisher, ISBN, Pages.
A theme's product card and product page show the attributes the set marks as
"show on card" / "show in specs". No theme-specific product tables.

Claims shown from these fields (organic, certified, warranty) must come from real
supplier data, as for BUBELLE (`CLAUDE.md` §6).

---

## 4. Security rules for appearance

- Themes are code reviewed in Git; no theme or plugin upload through admin.
- All admin text and rich text is sanitised; section settings are validated against their schema.
- Custom CSS is Owner-only, size-limited and stripped of `@import` from unknown hosts and `expression()`/`url(javascript:…)`.
- Analytics IDs are validated by format and rendered by our own snippet templates.
- Arbitrary custom JS is off (D-14 default). If the owner ever enables it, it must be Owner-only, audit-logged, and the CSP must allow it, which weakens XSS protection for the whole storefront.
- Video embeds allowed only from allow-listed hosts.
- Every Appearance change is in the activity log.

---

## 5. Performance rules

- Only the active theme's code and fonts ship to the browser (themes are separate chunks).
- Fonts self-hosted via `next/font`, max 2 families per theme.
- Published appearance JSON is cached and served with the page; no extra client round trips.
- Sections below the fold lazy-load images; the hero image is the LCP priority image.
- Core Web Vitals targets apply to **every** theme and are tested per theme before release.
