# Universal Store Platform — API Contract (v1)

**Status:** Proposed (Phase 0). The machine-readable OpenAPI 3.1 spec will be generated
from this document at the start of Phase 1 (`backend/openapi.yaml`) and is the source of
frontend TypeScript types. Fields marked **PENDING D-n** depend on an owner decision.

Base URL: `https://api.bubelle.com/api/v1` · JSON only · UTF-8.

---

## 1. Conventions

### 1.1 Money
All amounts are **integers in paisa** with an accompanying formatted string:

```json
{ "amount": 125000, "currency": "BDT", "formatted": "৳1,250" }
```

### 1.2 Success envelope

```json
{ "data": { }, "meta": { } }
```

Lists add pagination:

```json
{
  "data": [ ],
  "meta": { "current_page": 1, "per_page": 24, "total": 132, "last_page": 6 },
  "links": { "next": "…?page=2", "prev": null }
}
```

### 1.3 Error format

```json
{
  "error": {
    "code": "validation_failed",
    "message": "The given data was invalid.",
    "fields": { "phone": ["Enter a valid Bangladeshi mobile number."] }
  }
}
```

| HTTP | `code` | When |
|---|---|---|
| 400 | `bad_request` | malformed JSON |
| 401 | `unauthenticated` | missing/expired token |
| 403 | `forbidden` | policy denied |
| 404 | `not_found` | unknown slug/reference |
| 409 | `idempotency_conflict` | same key, different payload |
| 409 | `item_unavailable` | an item went out of stock or inactive before checkout (includes `items` detail) |
| 409 | `price_changed` | cart price differs from current price (includes new quote) |
| 422 | `validation_failed` | Form Request failure |
| 429 | `rate_limited` | throttled (`Retry-After` header) |
| 500 | `server_error` | no stack trace, has `request_id` |

### 1.4 Headers

| Header | Use |
|---|---|
| `Authorization: Bearer <token>` | customer endpoints (Sanctum). Sent by Next.js server, not the browser. |
| `X-Cart-Token` | guest cart token |
| `Idempotency-Key` | required on `POST /orders`, `POST /payments/*/initiate` (UUID v4) |
| `Accept-Language` | Not used yet (D-6 default: single language). Reserved for a later Bengali locale. |
| `X-Request-Id` | echoed in responses and logs |
| `X-Client-IP` | Shopper IP forwarded by the storefront server. Laravel trusts it **only** together with a valid `X-Storefront-Secret` (middleware `TrustStorefrontClientIp`), so per-IP rate limits and the order's `ip_address` count the shopper, not the storefront server. |

### 1.5 Rate limits (initial)

| Endpoint group | Limit |
|---|---|
| Public catalog GET | 120/min per IP |
| Search | 30/min per IP (`/search`), 90/min per IP (`/search/suggest`) |
| Cart writes | 60/min per cart |
| `POST /orders` | 5/min per IP and per phone |
| Auth (login, register, password reset, OTP) | 5/min per identifier (phone/email, normalised) + 20/min per IP. The IP limit is looser because many BD mobile users share carrier IPs. |

---

## 2. Public catalog and content

### `GET /appearance` (built, P1-8a)
The store's **published** appearance (`Cache-Control: public, max-age=60`; Next.js caches it under tag `appearance`). Before anything is published it returns the default theme's defaults with `version: null`. With `?preview=<signed token>` (from Appearance → Preview draft, valid 1 hour) it returns the draft with `Cache-Control: no-store`; a bad or expired token is `403`. The storefront server can also read the draft (while an editor is in preview) with headers `X-Storefront-Preview: 1` and `X-Storefront-Secret: <STOREFRONT_SECRET>`; a wrong secret silently returns the published version. Same for `GET /sections`.

```json
{
  "data": {
    "preview": false,
    "version": { "id": 12, "published_at": "…" },
    "store": { "name": "BUBELLE", "currency": "BDT", "currency_symbol": "৳" },
    "theme": "baby",
    "design": { "colors": { "primary": "#B83E70", "secondary": "…", "accent": "…", "background": "…", "surface": "…",
                            "text": "…", "muted": "…", "success": "…", "warning": "…", "danger": "…" },
                "fonts": { "heading": "Nunito", "body": "Nunito" }, "radius": "rounded", "button_style": "solid",
                "header_style": "classic", "header_color": "light", "header_sticky": false, "menu_style": "mega", "footer_style": "columns", "footer_color": "light", "dark_mode": "switch", "product_card_style": "soft",
                "logo": { "url": "…", "alt": "…", "width": 240, "height": 80 }, "mobile_logo": null, "logo_dark": null, "favicon": null,
                "home_seo": { "title": null, "description": null } },
    "custom_css": null,
    "verification": { "google": "…" },
    "tracking": { "gtm_id": null, "ga4_id": "G-XXXX", "pixel_id": "1234…" },
    "menus": {}, "widgets": {}, "sections": [], "banners": []
  }
}
```

**Menus (built, P1-8b):** only active locations (`primary`, `top_bar`, `header_cta`, `mobile`, `footer_1..3`): `{ "title": null, "style": "mega", "items": [ { "label": "Baby", "url": "/baby/", "new_tab": false, "children": [ … ] } ] }`. Category and product links are resolved to their current URL; hidden categories and unpublished products are dropped (with their sub-items). A category link with "include sub-categories" lists its visible children. Max 3 levels.

**Widgets (built, P1-8b):** non-empty areas (`footer_1..4`, `footer_bottom`), each a list of `{ "type": "text|links|contact|social|payment_icons|app_links", "data": { "title": …, … } }`. Text is sanitised HTML; links are safe URLs; social links are https only. `social` also has `look` (`outline` theme colour, `filled` network colours) and covers facebook, instagram, youtube, tiktok, x, linkedin, pinterest, whatsapp. `app_links` = `{ text, google_play, app_store }` (https, at least one link), shown as text badges without store artwork. In the `brand` footer style the logo + `footer_1` widgets form a wide first column and every other menu/widget column follows it (up to 6 columns).

**Banners (built, P1-8c):** only enabled, in-schedule banners: `{ "id", "kind": "popup|top_bar", "text", "image": {url,alt,width,height}|null, "mobile_image", "link", "button_label", "pages": "all|home", "frequency": "every_visit|once_per_session|once_per_day|once", "ends_at" }`. The storefront enforces the frequency per visitor (local storage keyed by `id`).

Tracking IDs come from Integrations → Marketing (P1-11).

Menu item URLs are resolved by the API (categories → full category path, products → root slug). Inactive/unpublished targets are dropped. Menus are max 3 levels.

### `GET /sections?page=home` (built, P1-8c)
Enabled, in-schedule sections of the published version (or the draft with `?preview=<token>`), in order. Only `page=home` exists for now (other pages → 404). Each item: `id` (stable uuid), `type`, `variant`, `title`, `visible_on` (`all|mobile|desktop`) plus type fields:

| type | fields |
|---|---|
| `hero_slider` | `slides[{image, mobile_image, heading, text, cta_label, link}]`, `tiles[{image, label, link}]` (0–2) |
| `image_banner` | `image, mobile_image, link` |
| `dual_promo` | `tiles` (2) |
| `marquee` | `messages[]`, `link` (respect `prefers-reduced-motion`) |
| `product_grid` | `source` (`featured|latest|sale|category|manual`), `products[]` (normal card shape; published only; hand-picked order kept), `view_all_link`, `banner` (optional side banner `{image, eyebrow, heading, text, cta_label, link, tone dark|light|primary}` or `null`); variants `grid`, `carousel`, `bordered` (shared cell borders, centered cards), `panel` (theme-colour block, banner text beside a card row) |
| `promo_strip` | `highlight` (e.g. "25%"), `highlight_note` ("OFF"), `heading`, `text`, `cta_label`, `link`, `image` (decorative background, alt ""); variants `dark`, `primary`, `light` |
| `deal_countdown` | `products[ProductCard]` whose running sale has a real end (`price.sale_ends_at`), soonest first; `source` `sale` (all) or `manual` (picked, still filtered); variants `grid`, `carousel`; dropped when none qualify. The storefront counts down per card |
| `offer_banners` | `items[{image, heading, text, cta_label, link}]`; variants `row` (2-4 equal), `feature` (exactly 3: one large + two stacked), `wide-narrow` (exactly 2); image alt is empty when a heading is shown |
| `category_showcase` | `categories[{id, name, url, image}]` (visible only); variants `circles`, `tiles`, `cards`, `carousel`, `mosaic` |
| `category_tabs` | `tabs[{id, name, url, products[ProductCard]}]` in staff order; variants `grid`, `carousel`; hidden or empty categories dropped; section dropped when no tab is left |
| `brand_showcase` | `brands[{id, name, link, logo{url, alt}}]` in staff order; variants `strip`, `grid`; only active brands with a logo; section dropped when none qualify |
| `service_cards` | `cards[{icon, title, text}]` |
| `testimonials` | `items[{name, location, quote}]` (real customer quotes entered by staff); variants `default` (cards grid), `carousel`, `quote` (one large quote per slide) |
| `product_reviews` | `reviews[{id, author, verified_buyer, rating, title, body, created_at, product{name, url, image}}]`: newest **approved** reviews of published products (setting `limit` 3–12); variants `grid`, `carousel`; dropped when there are none |
| `video` | `url` (https YouTube/Vimeo only) |
| `rich_text` | `html` (sanitised) |
| `faq` | `items[{question, answer}]` (answer sanitised HTML; storefront emits FAQPage JSON-LD) |

A product or category section with nothing to show is omitted. `Cache-Control: public, max-age=60` (preview: `no-store`).

### `GET /categories`
Tree of visible categories, max 3 levels: `id, name, slug, path, url, image ({url, alt} or null), children[]`. A category is visible only if it and all its ancestors are active. Cached; cleared on any category change.

### `GET /categories/{path}`
`path` is the full category path, e.g. `baby/clothing/rompers`. Returns category, breadcrumb (every level), visible subcategories (`children`: `[{ name, url, image }]`, empty for a leaf; the storefront shows them as links above the products), SEO, available filters for this category, first page of products, and the SEO content blocks:

```json
"content": {
  "intro_html": "<p>…</p>",
  "bottom_html": "<h2>…</h2><p>…</p><table>…</table>",
  "price_table": [ { "name": "…", "url": "/cotton-romper/", "price": {…money}, "availability": "in_stock" } ],
  "faqs": [ { "question": "…", "answer_html": "<p>…</p>" } ]
}
```

Also returned: `id, name, slug, path, url, depth, image, breadcrumb [{name,url}], seo {title, description, canonical, robots, og_title, og_description}` (title falls back to the name, robots to `index,follow`, canonical = `STOREFRONT_URL` + url). Also `products` (first 24 cards, newest first, including sub-categories), `products_meta {current_page, per_page, total, last_page}` and `filters { brands: [{slug,name}], attributes: [{slug,name,values:[{slug,label}]}], price: {min,max} }` built only from filterable attributes and brands present in the category. Further pages: `GET /products?category=<path>&page=2`.

`price_table` is `null` unless `show_price_table` is on; it lists active products in the category (max 50) from live data. All HTML is already sanitised by the API. Empty slots are `null` / `[]`.
Query: same as `GET /products`.

### `GET /products`
| Param | Example | Notes |
|---|---|---|
| `category` | `baby-clothing` | slug |
| `brand` | `brand-a,brand-b` | |
| `attr[size]` | `0-3m,3-6m` | attribute slug → value slugs |
| `price_min`, `price_max` | `50000` | paisa |
| `in_stock` | `1` | |
| `sort` | `newest`, `price_asc`, `price_desc`, `best_selling` | |
| `page`, `per_page` | `1`, `24` | `per_page` max 48 |

Product card shape:

```json
{
  "id": 41,
  "slug": "premium-cotton-baby-romper",
  "name": "Premium Cotton Baby Romper",
  "type": "variable",
  "image": { "url": "…", "alt": "…", "width": 800, "height": 800 },
  "price": { "min": {…money}, "max": {…money}, "regular_min": {…money}, "on_sale": true, "discount_percent": 20, "sale_ends_at": "2026-12-24T12:00:00Z" },  // on_sale = a sale is running now; discount_percent = biggest saving among variants on sale, rounded down (null when none); sale_ends_at = soonest real end of a running sale or null; variants in the product detail carry their own sale_ends_at
  "availability": "in_stock",
  "brand": { "name": "…", "slug": "…" }
}
```

`availability`: `in_stock` | `out_of_stock`. It is the manual stock status set by staff; there are no stock counts. A product is `in_stock` if any active variant is.

**As implemented (P1-3d):** cards also carry `url` (`/slug/`); `image` is `{ id, url, alt, width, height, variant_id }` from the media library (alt falls back to the media alt, then the product name), `null` if none; `brand` is `null` when unset or hidden; `rating` is `{average, count}` from approved reviews or `null`. Only `active` products with at least one active variant are listed. `category` takes a full category **path** (`baby/clothing`) and includes sub-categories; unknown path → 404. `price_min`/`price_max` match products whose price range overlaps. Invalid `sort`/`per_page` → 422. Cost price is never returned.

### `GET /products/{slug}`
Also returns `specification_groups: [{ title, rows: [{ name, value }] }]` (staff-written sections, may be empty) next to `specifications` (attribute details).


```json
{
  "data": {
    "id": 41, "slug": "…", "name": "…", "type": "variable",
    "short_description": "…", "description_html": "…(sanitised)",
    "key_features": ["…"], "care_instructions": "…", "age_guidance": "…",
    "brand": {…}, "breadcrumb": [{ "name": "Baby", "url": "/baby/" }, …],
    "images": [ {…} ],
    "attributes": [
      { "slug": "size", "name": "Size", "display": "select", "is_variation": true,
        "values": [ { "slug": "0-3m", "label": "0–3M" } ] }
    ],
    "variants": [
      { "id": 301, "sku": "BB-RMP-001-PK03",
        "options": { "size": "0-3m", "colour": "pink" },
        "price": {…money}, "regular_price": {…money},
        "availability": "in_stock", "max_qty": 10, "image_id": 12 }
    ],
    "bundle_items": null,
    "related": [ …product cards ],
    "upsells": [ …product cards ],
    "frequently_bought_together": [ …product cards + "variant_id" ],
    "seo": { "title": "…", "description": "…", "canonical": "…", "robots": "index,follow", "og_image": "…" },
    "content": { "intro_html": "…", "bottom_html": "…", "faqs": [ { "question": "…", "answer_html": "…" } ] },
    "rating": null
  }
}
```

`rating` is `{average, count}` from approved reviews by verified buyers (average rounded to 1 decimal), or `null` when there are none. As implemented: inactive variants are omitted; each variant also has `label` ("0–3M / Pink"); `max_qty` is the Business settings "max quantity per item" (default 5); `vat` is `{ rate: "15", included_in_price: false }`: prices are VAT-exclusive and VAT is added at checkout (D-12); `specifications` lists descriptive attributes `[{name, value}]`; `seo.description` falls back to `short_description`; `related` is the staff-chosen Related products (Product data → Linked products), else up to 8 other live products from the product's primary category (newest first, card shape); `upsells` and `frequently_bought_together` (max 4) are staff-chosen, live products only, in staff order; FBT items keep normal prices (no extra discount) and carry `variant_id` only for one-variant products (null → shopper must choose options on that product's page); `seo.canonical` is the staff canonical URL when set, else the product URL; `seo.keywords` lists meta keywords; `tabs` is `{shipping_return, warranty}`, each `{html, page_url}` or `null`: the product's own text (`shipping_return_html`/`warranty_html`), else the published content page chosen in Business settings (`page_url` set), else `null` so the storefront hides the tab. Draft/archived products → 404. `bundle_items` (bundles only): `[{ product_name, variant_label, quantity }]`, contents for display.

### `GET /products/{slug}/reviews?page=1` (built)
Approved reviews, newest first, 10 per page: `data[{id, author, verified_buyer: true, rating, title, body, created_at}]` (`author` is first name + last initial, e.g. "Rina K."), `summary{average, count, distribution{"5":n,…,"1":n}}`, `meta` (pagination). 404 for unpublished products. `Cache-Control: public, max-age=60`.

### `GET /search?q=romper&page=1` (built, P1-9d)
Same card shape. `q` min 2 chars. Matches name, SKU, brand, category.

As implemented: `q` 2–100 characters; up to 5 words are used and **every word must match** the product name (contains), an active variant SKU (prefix), the active brand name (contains) or a visible category name (contains, sub-categories included). Case-insensitive; `%` and `_` are literal. Params: `sort` = `relevance` (default: exact name, then name starts with, then contains; newest breaks ties) | `newest` | `price_asc` | `price_desc`; `in_stock=1`; `page` (max 100); `per_page` (max 48). `meta.query` echoes the trimmed query. Only published products with an active variant. Rate limit 30/min per IP.
### `GET /search/suggest?q=rom` (built, P1-9d)
Max 8 suggestions: `{ type: product|category, label, url }`. Up to 3 matching categories first, then products in relevance order. Rate limit 90/min per IP (called while typing, debounced).

### `GET /resolve?path=/premium-cotton-baby-romper/`
Resolves any storefront path (root-level product/page/category, or a 2–3 segment category path):
- category: `{ "data": { "type": "category", "path": "baby/clothing", "id": 7 } }`
- redirect: `{ "data": { "type": "redirect", "redirect_to": "/baby-care/clothing/", "status": 301 } }` (hit counter incremented)
- product: `{ "data": { "type": "product", "slug": "cotton-romper", "id": 41 } }` (published products with an active variant only)
- page: `{ "data": { "type": "page", "slug": "delivery-policy", "id": 3 } }` (published pages only; drafts → 404) (built, P1-9e)
Paths are matched without leading/trailing slashes and lower-cased. More than 3 segments → `404`.
Root-level URLs are the owner's choice (2026-12-13), so the storefront calls this for every root path that is not a fixed route. Unknown path → `404`.

### `GET /pages/{slug}` (built, P1-9e)
A published content page (delivery, returns, privacy, terms, about …): `{ id, title, slug, url, body_html (sanitised), updated_at, seo { title, description, canonical, robots, og_title, og_description }, faqs [{ question, answer_html }] }`. Drafts and unknown slugs → `404`. Page text is written by the store in Content → Pages; nothing is generated.

### `GET /blog?page=1` and `GET /blog/{slug}` (built, Phase 2B)
Blog list, 12 per page, newest first: `{ data: [{ id, title, slug, url: "/blog/{slug}/", excerpt, author_name, image { url, alt, width, height } | null, published_at, updated_at }], meta { current_page, per_page, total, last_page } }`. A post: the same fields plus `body_html` (sanitised), `reading_minutes`, `seo { … }` (description falls back to the excerpt) and `faqs`. Only Published posts whose `published_at` has passed are shown; drafts, scheduled posts and unknown slugs → `404`. A renamed post's old URL is a redirect in `GET /resolve?path=/blog/old-slug/`. Text is written by the store in Content → Blog posts.

### `GET /settings/public` (store name, currency, support phone, WhatsApp link). Homepage data comes from `GET /sections?page=home`.

### `GET /sitemap` (built, P1-9b)
Used by the storefront's `/sitemap.xml`: `{ "data": { "categories": [{ "url": "/baby/", "updated_at": "…" }], "products": [{ "url": "/cotton-romper/", "updated_at": "…" }], "pages": [{ "url": "/delivery-policy/", "updated_at": "…" }], "posts": [{ "url": "/blog/newborn-checklist/", "updated_at": "…" }] } }`. Visible categories, published pages and published products with an active variant only; pages whose SEO robots contains `noindex` are left out; max 45,000 products. `Cache-Control: public, max-age=300`.

---

## 3. Shipping

Owner decision D-5: same model as the owner's FlowTech store. Staff define delivery **zones** (a list of districts and/or police stations, or one "everywhere else" zone) and, per zone, delivery **options**: flat rate (per order, or per shipping class), free delivery (optional minimum order) and store pickup. Zone match is most specific first: police station → whole district → "everywhere else". Charges are always computed on the server.

### `GET /shipping/areas`
The 64 districts with their police stations, for the District → Police station address fields. Cacheable 5 min.

```json
{ "data": [ { "district": "Dhaka", "police_stations": ["Adabor", "Badda", "…"], "served": true } ] }
```
`served` = an active zone with at least one active option covers the district.

### `POST /shipping/estimate`
Request: `{ "district": "Dhaka", "police_station": "Mirpur Model", "items": [ { "variant_id": 301, "quantity": 2 } ] }` (1–50 lines, quantity 1–99). Names are matched case-insensitively and returned in canonical spelling.

```json
{ "data": { "district": "Dhaka", "police_station": "Mirpur Model", "served": true, "zone": "Inside Dhaka",
  "subtotal": {…money},
  "options": [ { "id": 4, "type": "flat_rate", "title": "Home delivery", "cost": {…money} },
               { "id": 5, "type": "free_shipping", "title": "Free delivery", "cost": {…money} } ] } }
```
- Free delivery appears only when the server-computed subtotal reaches its minimum.
- Per-class flat rate: base cost + one charge per shipping class in the cart; products with no class (or a class without a cost on that option) share one "no class" charge.
- Unknown district/police station → `422` (`fields.district` / `fields.police_station`); unknown, inactive or unpublished variant → `422` (`fields.items`). No zone → `200` with `served: false, options: []`.
- Rate limit 60/min per IP.

---

## 4. Cart

Guest carts are identified by `X-Cart-Token`. The token (48 chars) is returned **once**, in `data.token`, by the request that creates the cart (`POST /cart` or the first `POST /cart/items`); the server stores only its SHA-256. Guest carts expire 30 days after the last change. A signed-in customer may send `Authorization: Bearer …` as well: their cart is keyed by account, and a guest cart sent alongside is merged into it (quantities summed, capped at `max_qty`) and deleted. Staff tokens are refused (`401`).

| Method | Path | Body |
|---|---|---|
| `POST` | `/cart` | — → creates cart (`201` with token) or returns the existing one |
| `GET` | `/cart` | — (no cart → empty cart, `token: null`) |
| `POST` | `/cart/items` | `{ variant_id, quantity }` → adds to the line if it exists |
| `PATCH` | `/cart/items/{id}` | `{ quantity }` |
| `DELETE` | `/cart/items/{id}` | — |
| `POST` | `/cart/coupon` | `{ code }` → re-priced cart; `422 fields.code` with the reason (not valid, not active yet, expired, minimum order, fully used, per-customer limit, not for these items / sale items). Rate limit `coupons`: 10/min per IP, 40/hour per cart. |
| `DELETE` | `/cart/coupon` | — |
| `POST` | `/cart/validate` | `{ district?, police_station?, shipping_method_id? }` → full quote with delivery options |

**Coupons (built, D-7):** one per cart. `coupon` in the cart response is `{ code, applied, message, description, discount, free_shipping }` or `null`. `applied: false` means the cart changed and the coupon no longer qualifies (`message` says why); `POST /orders` then answers `409 coupon_invalid` until it is removed or the cart qualifies again. Each item has `discount` (its share); VAT is charged on the price after discount; `totals.total = subtotal − discount + vat + shipping`. Free-delivery coupons make `totals.shipping` 0. The per-customer limit counts the checkout phone number (and the signed-in customer's phone on cart quotes); orders that were cancelled don't count. Orders return `coupon` (the code) and `items[].discount`.

Cart response:

```json
{
  "data": {
    "token": null,
    "items": [
      { "id": 9, "variant_id": 301, "product_name": "…", "product_url": "/cotton-romper/", "variant_label": "0–3M / Pink",
        "sku": "…", "image": {…}, "quantity": 2, "unit_price": {…money},
        "line_total": {…money}, "vat_rate": "15", "availability": "in_stock", "max_qty": 5,
        "notices": ["price_changed"] }
    ],
    "coupon": null,
    "totals": { "subtotal": {…}, "vat": {…}, "discount": {…}, "shipping": null, "total": {…} },
    "shipping_options": null,
    "valid_for_checkout": true,
    "cross_sells": [ …product cards ]
  }
}
```

- Totals are recalculated by the server on every response from current prices; the client never sends prices (extra fields are ignored).
- Prices are VAT-exclusive (D-12). VAT per line = round-half-up(line total × rate); `total = subtotal + vat + shipping`.
- `notices`: `price_changed` (price differs from when it was added), `unavailable` (inactive, out of stock or unpublished; left out of totals), `quantity_over_limit` (the max was lowered after adding). Any of the last two → `valid_for_checkout: false`.
- `cross_sells`: up to 4 staff-chosen cross-sells of the products in the cart (live only, minus products already in the cart).
- Errors: variant not purchasable → `409 item_unavailable`; quantity outside 1…`max_qty` → `422 fields.quantity`; more than 50 lines → `422 fields.variant_id`; item of another cart → `404`.
- `/cart/validate`: with `district` (and optional `police_station`) returns `shipping_options` (`[{id, type, title, cost, selected}]`) for that address; `shipping_method_id` must be one of them (`422 fields.shipping_method_id`), and then `totals.shipping` is set.
- Rate limit 60/min per IP.

---

## 5. Checkout and orders

### `POST /orders` (built, P1-6b)
Headers: `Idempotency-Key` (required, ≤255 chars), `X-Cart-Token` or `Authorization: Bearer` (customer token). Rate limit: 10/min per IP and 20/hour per phone.

```json
{
  "customer": { "name": "…", "phone": "01XXXXXXXXX", "email": null },
  "address": { "district": "Dhaka", "police_station": "Gulshan",
               "address_line": "…", "landmark": null },
  "shipping_method_id": 2,
  "payment_method": "cod",
  "payment_plan": null,
  "customer_note": "…",
  "expected_total": 152000
}
```

- No price, discount or total field is accepted. `expected_total` (paisa) is what the customer saw; it is only compared with the server total.
- District and police station must come from `GET /shipping/areas`. All four address fields except `landmark` are required.
- Server, in one transaction: re-quotes the cart (current prices, VAT per product, delivery charge for the address), checks every line is active, in stock and within the quantity limit, creates the order with item/address snapshots and the first status entry, then empties the cart. Placing an order never changes stock status (D-1/D-2). Notifications are added with the SMS/email adapters.

`201 Created`:

```json
{ "data": { "reference": "BB-7K3Q9M", "status": "pending", "payment_status": "unpaid",
  "fulfilment_status": "unfulfilled", "payment_method": "cod", "placed_at": "…",
  "tracking": { "purchase_sent": false, "event_id": "BB-7K3Q9M" },
  "customer": {…}, "address": {…}, "shipping": { "title": "…", "cost": {…} },
  "items": [ … ], "totals": { "subtotal", "vat", "discount", "shipping", "total" },
  "timeline": [ { "status": "pending", "at": "…" } ],
  "access_token": "…", "tracking_url": "/order/BB-7K3Q9M?t=…" } }
```

The access token is shown only here; the server stores its hash.

Online payment (2027-01-02): `payment_method` is `cod`, `bkash` or `nagad` (only gateways switched on in Integrations → Payment gateways; others `422`). For bKash/Nagad, `payment_plan` is required: `advance` (pay the delivery charge now, the courier collects the rest) or `full`. `advance` with free delivery → `409 advance_unavailable`. The order is created `unpaid` like COD; the `201` body then also has `payment_redirect: { url, error }`: `url` is the gateway page, or `null` with `error` when the gateway could not start (the order stays placed and the customer can retry from the order page).

The order payload has `payment`: `{ plan, paid, due, can_pay, pay_amount, payments: [{ gateway, amount, status, trx_id (paid only), at }] }` (money objects). `payment_status` can be `unpaid`, `partially_paid` or `paid`.

| Error | When |
|---|---|
| `400 idempotency_key_required` | header missing or too long |
| `409 idempotency_conflict` | same key, different payload or caller |
| `409 idempotency_in_progress` | same key while the first request is still running |
| `409 cart_empty` | no cart or no items |
| `409 item_unavailable` | a line is unavailable or over the limit; `details.variant_ids` |
| `409 price_changed` | server total ≠ `expected_total`; `details.totals` has the new totals; nothing is created |
| `409 too_many_open_orders` | the phone already has the Business-settings maximum of open COD orders (D-4); `details.open_orders`, `details.limit` |
| `403 phone_blocked` | phone is on the staff block list (D-4) |
| `422` | validation, including a delivery option that does not cover the address (`shipping_method_id`) |

Replaying the same key + payload returns the same `201` body (stored encrypted for 24 hours). A failed attempt releases the key so the client can retry with it.

### `GET /orders/{reference}?t={access_token}`
Guest order lookup (30/min). Needs the access token from placement, or a customer Bearer token for the customer's own order; anything else is `404` (no reference probing). Returns status, timeline, items, totals, masked phone (`017******78`) and district/police station only (no street address, since links get forwarded).

`POST /orders/{reference}/tracking/purchase-sent?t=…` marks the browser `purchase` event as sent (idempotent), so the confirmation page never fires it twice (`docs/TRACKING.md` §3). Optional body: `ga_client_id`, `fbp`, `fbc`, `user_agent` (format-checked, dropped if invalid); the first call starts the server-side Meta Purchase (§3.1).

### `POST /orders/{reference}/cancel?t={access_token}` (customer, built)
Same access rules as the lookup (token, or the owning customer's Bearer token; otherwise `404`). Body: `{ "reason": "…" }` (optional, ≤200). Allowed only while `status = pending` (D-8); otherwise `409 cannot_cancel`. Returns the order payload (`status: cancelled`). The lookup payload has `can_cancel`.

---

### `POST /orders/{reference}/returns?t={access_token}` (customer, built, D-9)
Same access rules as the lookup. `multipart/form-data`: `items[i][order_item_id]`, `items[i][quantity]` (0 lines are skipped, at least one > 0), `reason` (`damaged`, `wrong_item`, `not_as_described`, `size_or_fit`, `changed_mind`, `other`), `details` (optional, ≤1000, tags stripped), `photos[]` (1–3 JPEG/PNG/WebP, ≤5 MB each). Allowed only while `status = delivered` and within 7 days of `delivered_at`, for items whose product is returnable and quantities not already in a request that wasn't rejected; otherwise `422` with the message under `error.fields.items` (or `items.{i}`). Throttle `returns` (10/hour per IP). Returns `201` with the order payload.

The order payload has `returns`: `{ window_ends_at, can_request, returnable: { "<order item id>": qty }, reasons: [{value,label}], requests: [{ reference ("ORD-…-R1"), status (requested/approved/rejected/refunded), status_label, reason, items: [{product_name, variant_label, quantity}], rejection_reason, refund: {amount {money}, method, at} | null, created_at }] }`, and `items[].id`. Photos are private: staff view them at `/admin/returns/photos/{id}` (orders.view). Staff approve/reject (orders.manage) and record a refund already paid by bKash/Nagad/bank/cash with a reference (orders.refund: Manager, Owner); the refund is at most the items' paid amount (after coupon share, with VAT) plus the delivery charge once when the reason is damaged or wrong item. Recording sets the order's `payment_status` to `partially_refunded` or `refunded`.

## 6. Payments (built 2027-01-02: bKash tokenized checkout, Nagad)

| Method | Path | Notes |
|---|---|---|
| `POST` | `/orders/{reference}/payments?t=…` | Same access rules as the order lookup; 10/min. Starts (or retries) the gateway payment for `payment.pay_amount` → `201 { "data": { "redirect_url": "…" } }`. `409 payment_unavailable` when nothing is payable (COD order, already paid, cancelled/shipped) or the gateway refuses. |
| `GET` | `/payments/{bkash\|nagad}/callback` | Where the gateway sends the shopper back (bKash `paymentID` + `status`, Nagad `payment_ref_id`); 60/min. **The query only identifies the payment**: the server then calls bKash execute / query payment status or Nagad verify, and records `paid` only if the gateway says so and the amount and invoice/order id match. Idempotent (row lock; a settled payment is not touched again). Redirects to the order page with `&payment=success\|pending\|cancelled\|failed` (a message only; the page reads the real state). |

A scheduler job (`payments:reconcile`, every 5 minutes) asks the gateway about payments still open after 3 minutes, so a shopper who closes the tab is still recorded; open payments older than a day are marked cancelled. `GET /appearance` lists the switched-on gateways in `payment_methods: [{ key, label }]`.

---

## 7. Customer auth and account

| Method | Path | Notes |
|---|---|---|
| `POST` | `/auth/register` | name, phone, email?, password, password_confirmation, device_name? → 201 + token |
| `POST` | `/auth/login` | `login` (phone in any BD format, or email) + password, device_name? → token |
| `POST` | `/auth/logout` | revokes the current token only → 204 |
| `POST` | `/auth/password/forgot` | email → always 202 with the same message (no account enumeration) |
| `POST` | `/auth/password/reset` | token, email, password, password_confirmation; revokes all tokens |
| `POST` | `/auth/otp/send`, `/auth/otp/verify` | **PENDING D-4** |
| `GET` | `/me` | profile |
| `PATCH` | `/me` | name, email (changing email clears `email_verified`). Phone change needs OTP (D-4), not allowed yet. |
| `GET` | `/me/orders`, `/me/orders/{reference}` | only own orders (policy-tested) |
| `GET/POST` | `/me/addresses` | |
| `PUT/DELETE` | `/me/addresses/{id}` | own addresses only |
| `GET/POST/DELETE` | `/me/wishlist` | Phase 2 |

**Implemented in P1-2b:** register, login, logout, password forgot/reset, `GET/PATCH /me`. Addresses wait for the delivery-area model (D-5).

**`GET /me/orders?page=` (built, P1-9f):** the customer's own orders, newest first, 10 per page: `{ data: [{ reference, status, placed_at, item_count (lines), total {money}, can_cancel }], meta {current_page,last_page,per_page,total} }`. Only orders placed while signed in are linked; guest orders with the same phone are **not** attached, because phones are unverified (D-4). Order detail: `GET /orders/{reference}` with the Bearer token (no `t` needed). `/me/orders/{reference}` is not a separate route.

**Storefront (P1-9f):** the browser never sees the API token. `/api/auth/login|register` keep it in an httpOnly `auth` cookie (SameSite=Lax, Secure on https, lifetime = `expires_in_minutes`); every storefront API route sends it as `Authorization: Bearer`. On a 401 the storefront drops the cookie and retries the call as a guest, so a stale sign-in never breaks the cart. `/api/auth/logout` revokes the token in Laravel and deletes the cookie. Pages: `/login/`, `/register/`, `/forgot-password/`, `/reset-password/` (target of the reset email), `/account/` (all noindex).

Token response:

```json
{ "data": { "token": "cst_…", "token_type": "Bearer", "expires_in_minutes": 43200,
  "customer": { "id": 1, "name": "…", "phone": "+8801712345678", "phone_verified": false,
                "email": null, "email_verified": false, "created_at": "…" } } }
```

Rules: phones are stored as E.164 (`+8801XXXXXXXXX`); customer passwords need 8+ characters with letters and numbers (breached passwords rejected in production); tokens carry the `customer` ability and expire after `SANCTUM_EXPIRATION` minutes (default 30 days). Staff and deactivated accounts cannot use these endpoints; wrong password, unknown account, staff and inactive accounts all get the same `422` on `login`. The admin session never authenticates API calls. Reset emails link to `STOREFRONT_URL/reset-password?token=…&email=…`.

---

### Wishlist (built 2026-12-25)

Signed-in customers only (Sanctum customer token, throttle 60/min); guests get `401` and the storefront sends them to sign in.

| Method | Path | Notes |
|---|---|---|
| `GET` | `/me/wishlist` | Saved products as product cards, newest first. Unpublished products drop out (the row is kept). |
| `GET` | `/me/wishlist/ids` | `{"data":[ids]}` so hearts can show filled. |
| `POST` | `/me/wishlist` | `{product_id}` → `201 {"data":[ids]}`; adding twice is fine; `422 product_id` when the product is not visible or the list has 200 items. |
| `DELETE` | `/me/wishlist/{product}` | → `200 {"data":[ids]}`; removing a missing item is fine. |

BFF: `/api/me/wishlist/`, `/api/me/wishlist/ids/`, `/api/me/wishlist/{id}/`. GA4 `add_to_wishlist` fires on save.

### Reviews (built, owner decision 2026-12-21)
- `GET /me/reviewable`: products from the customer's **delivered** orders (placed while signed in) that they have not reviewed: `data[{id, name, url}]`.
- `POST /me/reviews` `{product_id, rating 1–5, title? ≤100, body 10–2000}` → 201 `{data:{id, status:"pending"}}`. 422 `product_id` when the customer has no delivered order with the product ("You can review products from your delivered orders.") or already reviewed it. Plain text only (tags stripped). Limit `reviews`: 10/min and 30/day per customer. The review is hidden until staff approve it in Admin → Catalog → Reviews.
- Storefront (built): the product page server-renders the star summary, the first 10 approved reviews and Product JSON-LD `aggregateRating`/`review` (only when `rating` is non-null). Browser calls go through the storefront's own routes: `GET /api/reviews/?product=<slug>&page=n` (cached, tag `products`), `GET /api/me/reviewable/`, `POST /api/me/reviews/` (same-origin JSON). The account page lists reviewable products with "Write a review" links to `<product-url>#write-review`.

## 8. Internal

| Method | Path | Notes |
|---|---|---|
| `POST` | Next.js `/api/revalidate` | Called by Laravel queue with shared secret + tags (`appearance`, `product:{id}`, `category:{id}`, …) |
| `GET` | Next.js `/api/preview?token=` | Enables draft preview for Appearance (signed, short-lived token) |
| BFF | Next.js `/api/cart/`, `/api/cart/items/`, `/api/cart/items/{id}/`, `/api/cart/quote/`, `/api/orders/`, `/api/orders/{reference}/`, `/api/orders/{reference}/cancel/` (built, P1-9c), `/api/orders/{reference}/returns/` (multipart: whitelisted fields, 1–3 photos checked for type/size before forwarding), `/api/search/`, `/api/search/suggest/` (built, P1-9d; GET, no cart token, shopper IP forwarded) | The browser only talks to the storefront. These routes forward to the Laravel endpoints above, keep the cart token in an httpOnly `cart` cookie (sent as `X-Cart-Token`, never returned to the browser), add `X-Storefront-Secret` + `X-Client-IP`, whitelist request fields, and reject writes whose `Origin` is not the store or whose body is not JSON (403/415). |
| — | Admin | No public admin API. Filament uses Laravel services directly (blueprint §18). |

### Courier webhooks (built 2026-12-24, D-5)

`POST /api/v1/webhooks/couriers/steadfast` — set this URL in the Steadfast portal. Header `Authorization: Bearer <token>`, where the token is the "Webhook bearer token" saved in Integrations → Courier → Steadfast (compared with `hash_equals`). No token saved or provider inactive → `404`; wrong token → `401`; no `notification_type` → `422`; otherwise `200 {"status":"success"}`. Throttle 240/min.

Body (Steadfast): `notification_type` (`delivery_status` | `tracking_update`), `consignment_id`, `invoice` (= our order reference), `status`, `cod_amount`, `delivery_charge` (taka), `tracking_message`, `updated_at` (`Y-m-d H:i:s`, Bangladesh time). Every event is stored in `courier_events`; an identical replay is ignored. Matching is by consignment id, then invoice. Only `delivery_status` = `delivered` moves a Shipped order to Delivered (no staff actor in history). `partial_delivered`, `cancelled`, `hold` etc. are recorded on the shipment only; staff act on them. Payment is never marked paid by a webhook: staff record "Cash collected" when the money arrives. An update older than the newest applied one does not overwrite it.

`POST /api/v1/webhooks/couriers/pathao` (built 2026-12-24) — set in the Pathao merchant panel. Header `X-PATHAO-Signature` must equal the "Webhook secret" saved in Integrations → Pathao (`hash_equals`); same 404/401/422 rules (422 when `event` is missing). Success is `202` with header `X-Pathao-Merchant-Webhook-Integration-Secret` (the "Webhook integration secret" setting, else Pathao's documented default), which Pathao checks when the webhook is added (`event: webhook_integration`, nothing stored). Body: `event` (`order.created`, `order.in-transit`, `order.delivered`, `order.partial-delivery`, `order.returned`, …), `consignment_id`, `merchant_order_id` (= our reference), `collected_amount`, `delivery_fee` (taka), `updated_at`. The event becomes the courier status (`order.partial-delivery` → `partial_delivery`); the same rules as Steadfast apply (only `delivered` moves the order).

`POST /api/v1/webhooks/couriers/carrybee` (built 2026-12-24) — header `X-Carrybee-Webhook-Signature` must equal the "Webhook signature" saved in Integrations → Carrybee. Every answer carries `X-CB-Webhook-Integration-Header` (setting, else Carrybee's documented default); an empty body is Carrybee's verification call (`202`, nothing stored). Body (top level or under `data`): `event` (`order.picked`, `order.delivery-on-hold`, `order.delivered`, `order.partial-delivery`, `order.returned`, …), `consignment_id`, `merchant_order_id`, `collected_amount`, `reason`/`remarks`, `timestamptz`. `order.created` / `order.updated` are stored without a status. Same status rules as the other couriers.

---

## 9. Contract tests

Every endpoint gets Laravel feature tests for: success shape, validation error shape,
unauthenticated/forbidden, and (where relevant) idempotent replay, unavailable item and
price-change conflict. The OpenAPI spec is validated in CI against responses.
