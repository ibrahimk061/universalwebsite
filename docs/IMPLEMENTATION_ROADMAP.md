# Universal Store Platform — Implementation Roadmap

**Status:** Proposed (Phase 0). The owner approved starting development on 2026-12-13. Where a decision in §2 was not
answered, the recommended option is applied as a **default the owner may change**.

Related: `docs/PROJECT_AUDIT.md`, `docs/ARCHITECTURE.md`, `docs/ERD.md`, `docs/API_CONTRACT.md`, `docs/THEME_SYSTEM.md`.

**Scope (owner decisions 2026-12-13):** a universal, theme-based e-commerce platform. One
codebase, one store per deployment (D-13). Each store picks a theme (Baby, Electronics,
Clothing, Books, Gadgets, Organic Food); the theme sets colours, fonts, header and menu
styles and default homepage sections, all adjustable in **Appearance** admin. BUBELLE is
the first store, on the Baby theme.

---

## 1. How every feature is built

Per `CLAUDE.md` §3 and §12, each backlog item follows the same loop:

1. **Understand** — restate the business rule and acceptance criteria; ask the owner if it touches money, stock, refunds, delivery or legal policy.
2. **Plan** — affected tables, endpoints, admin screens, security and SEO impact.
3. **Implement** — small PR, thin controllers, domain services, policies, Form Requests.
4. **Test** — feature tests for success, validation, unauthorised access and edge cases (stock, duplicates, concurrency); frontend tests for interactive flows.
5. **Production check** — CI green (lint, types, tests, build), `code-review` and `qa-security-review` skills run on the diff, docs updated.
6. **Done** only when all of the above pass. Results are reported with exact commands run.

---

## 2. Owner decisions

**Blocking** = must be answered before the listed item starts. Claude will not assume any of these.

| # | Question | Options | Recommendation | Blocks |
|---|---|---|---|---|
| ~~D-1~~ | When is stock deducted for a COD order? | **Resolved 2026-12-13:** no stock quantities on the website; manual in/out-of-stock status only. Nothing is deducted. | — | — |
| ~~D-2~~ | How does bundle / gift-set stock work? | **Resolved 2026-12-13:** a bundle has its own manual in/out-of-stock status, like any variant. | — | — |
| ~~D-3~~ | Product URL shape, given categories also live at root? | **Resolved 2026-12-13:** root-level URLs: `domain/product-name/`, `domain/page-name/`, `domain/category/`. One shared `slugs` table enforces uniqueness across products, pages and top-level categories, plus reserved system words. Categories nest up to 3 levels in the URL (`domain/category/sub-category/child-category/`) and menus are max 3 levels (built in Appearance → Menus). | — | — |
| ~~D-4~~ | **Decided 2026-12-13:** staff call-confirmation + max open COD orders per phone (Business settings, default 3) + manual phone block list; no OTP for now. Was: What COD fraud controls do we need? | Any combination: phone OTP before order; staff call-confirmation (Pending → Confirmed); max open COD orders per phone; block phones with N refusals; advance payment above a value. | Start with staff call-confirmation + per-phone open-order limit + manual block list. Add OTP when an SMS provider is chosen. | P1-6 Checkout |
| ~~D-5~~ | **Decided 2026-12-13:** same as the owner's FlowTech store: zones of districts/police stations (64-district list), flat rate per order or per shipping class, free delivery over a minimum, store pickup; couriers Steadfast/Pathao/Carrybee under an Integrations menu. Was: Where does address data come from, and how do delivery zones map? | (a) Our own BD division/district/upazila dataset, zones map to districts. (b) The first courier's area list (Pathao/Steadfast/RedX…). | Pick the first courier now; if their area API is usable, use (b) so Phase 2 integration needs no data migration. | P1-5 Shipping |
| D-6 | How is Bengali supported? | **Default applied 2026-12-13 (owner may change):** (b) English site; Bengali text only where staff write it; no `/bn/` URLs yet. Base text columns hold the default language. A full Bengali locale can be added later with a separate `translations` table and `/bn/` routes, without changing existing tables. | — | — |
| **D-7** | Coupon rules? | One coupon per order vs. stacking; works on sale items or not; per-customer limit (by account or phone); global limit; min order; free-delivery coupons. | One coupon per order, not on sale items unless coupon says so, per-phone limit. | P2 Coupons |
| ~~D-8~~ | **Decided 2026-12-13:** customer only while Pending; staff until Shipped, and after Confirmed only Manager/Owner. Was: Who can cancel an order, and when? | Proposed state machine in `ARCHITECTURE.md` §6. | Customer: only while Pending. Staff: until Shipped; after Confirmed needs Manager. | P1-7 Order admin |
| **D-9** | Return and refund policy? | **Decided 2026-12-21 (owner accepted defaults):** request within 7 days after delivery from the order page with reason + 1–3 photos; staff approve/reject; per-product "Not returnable" flag; COD refunds paid by bKash/Nagad/bank and recorded by staff with a reference; delivery charge refunded only for damaged/wrong items. Policy page text still comes from the owner. | Built (returns PR) | P1-7 (returns), policy pages |
| D-10 | Phase 1 admin roles? | **Default applied 2026-12-13 (owner may change):** 4 roles (Owner, Manager, Order & Support, Content Editor) built on granular permissions (`ARCHITECTURE.md` §8). | — | — |
| **D-11** | Hosting, media storage, SMS/email provider? | VPS vs. managed; local disk vs. S3-compatible + CDN; SMS provider. | Decide before P1-9 (staging). | P1-9 |
| ~~D-12~~ | **Decided 2026-12-13:** prices are VAT-exclusive; Owner manages VAT rates (e.g. 5/10/15%) with a default and per-product override; VAT added at checkout and shown on the invoice. | — | — | P1-6 (totals display) |
| ~~D-13~~ | One store per install, or many stores in one install? | **Resolved 2026-12-13:** one codebase, one store per deployment. | — | — |
| D-14 | Should Appearance → Customise allow arbitrary custom JavaScript? | **Default applied 2026-12-13 (owner may change):** no. Custom CSS (Owner only) and analytics ID fields (GA4, GTM, Meta Pixel) only. | — | — |
| D-15 | Build all 6 themes before the first launch, or launch BUBELLE on the Baby theme first? | **Default applied 2026-12-13 (owner may change):** Baby theme in Phase 1; the other five themes in Phase 2A. | — | — |
| **D-16** | (Baby theme: owner chose Claude's own design, 2026-12-13.) What should each theme look like? | Owner supplies 1–3 reference sites or screenshots per theme, or a designer produces mockups. | References per theme before that theme starts. Claude will not copy another brand's design. | Each theme's build |
| **D-17** | When does a COD order count as a "purchase" for GA4 / Meta ads? | (a) When the order is placed (standard; ads optimise faster but include orders later cancelled or refused). (b) Only when staff confirm it, sent server-side. (c) Both: browser purchase at placement, plus a server-side "confirmed" / "delivered" event for reporting. | (c) | P1-11 Tracking |
| **D-18** | Show a cookie consent banner on BUBELLE? | (a) Yes, with Google Consent Mode v2. (b) No banner; tracking on by default, disclosed in the privacy policy. | Confirm the legal requirement for Bangladesh with an adviser; the feature is built either way. | P1-11 Tracking |

Non-blocking preferences (sensible defaults will be proposed in the related PR): guest cart expiry (30 days), max quantity per line (10), order reference format.

---

## 3. Phases

| Phase | Goal | Exit criteria |
|---|---|---|
| **0 Discovery** | Docs in this folder approved; D-4…D-6, D-8, D-10 answered | Owner approves PR |
| **1 Core commerce + theme engine** | A customer can find a product, add variants to cart, place a COD order; staff can manage catalog, stock status and orders; the store runs on the theme engine with the **Baby** theme, and Appearance admin (Themes, Design, Customise, Menus, Widgets, Sections, Banners) works with draft/preview/publish. BUBELLE launches. | Release checklist §5 passes on staging |
| **2A Theme pack** | Electronics, Clothing, Books, Gadgets, Organic Food themes, extra header/menu/section variants, attribute-set presets per industry | Each theme passes the theme checklist (§4.1) |
| **2B Professional storefront** | Coupons, accounts, wishlist, reviews, blog, payment gateway, courier, notifications, Bengali per D-6 | Per-feature acceptance + regression suite |
| **3 Operations** | Suppliers, purchase orders, reports, CRM, abandoned cart, automation | |
| **4 Expansion** | Multiple warehouses, wholesale, loyalty, mobile API | Only if business needs it |

---

## 4. Phase 1 backlog

Order is the dependency order. Each item is one or a few PRs.

### P1-1 Repository scaffolding & CI
- **Do:** `backend/` Laravel 13 + Filament 5, `frontend/` Next.js 16 TypeScript strict + Tailwind, `.gitignore`, `.env.example` for both, Docker Compose (MySQL 8, Redis, Mailpit), GitHub Actions (PHP lint/Pint, PHPStan/Larastan, Pest/PHPUnit; ESLint, `tsc --noEmit`, Vitest, `next build`), README setup steps.
- **Acceptance:** fresh clone → `docker compose up` + documented commands run both apps; CI green on an empty test; no secrets committed.
- **Depends on:** approval of this roadmap.

### P1-2 Auth, roles, admin shell, audit log
- **Do:** staff login on admin host with 2FA, roles per D-10, permission seeder, activity log, customer auth (Sanctum) endpoints.
- **Acceptance:** each role can reach only its screens (tested per role); 2FA enforced for Owner/Manager; login rate-limited; activity log records role changes.
- **Depends on:** P1-1, D-10.

### P1-3 Catalog
Delivered in parts: **P1-3a** slugs, redirects, categories (admin + public API), SEO metadata, FAQs, rich-text sanitiser; **P1-3b** brands, attributes + values, attribute sets (admin); **P1-3c** products and variants (generator, SKUs, prices); **P1-3d** images and public product API.
- **Do:** categories (tree), brands, attributes + values, attribute sets per industry, products (simple/variable/bundle), variants with generator, images with alt text, SEO fields, SEO content blocks (top intro, bottom rich text, FAQ list, optional category price table; `ARCHITECTURE.md` §5.1), slug + redirect on change, Filament resources (form tabs per blueprint §10.3), public catalog endpoints.
- **Acceptance:** unique SKU and combination enforced; generator warns above 50 combinations and never overwrites existing SKUs; simple product has one variant; public API hides cost price and draft products; category tree limited to 3 levels with full-path URLs; renaming or moving a category creates 301s for it and all its descendants; product slug change creates 301; a slug already used by any product, page, top-level category or reserved word is rejected.
- **Depends on:** P1-2, **D-6**.

### P1-4 Stock status (manual)
- **Do:** `stock_status` on variants, quick in/out-of-stock toggle and bulk action in Filament, out-of-stock filter in admin, activity-log entry on every change. No quantities, warehouses or ledger (owner decision 2026-12-13).
- **Acceptance:** only permitted roles can change status (tested per role); every change logged with actor and old/new value; out-of-stock variant hidden from add-to-cart and rejected by the API; bulk action reports partial failures.
- **Depends on:** P1-3.
- **Built:** `StockStatusService` (single + bulk, max 500, per-variant result), Filament **Catalog → Stock status** page (Owner, Manager, Order & Support), "Has out-of-stock variants" filter on Products. The API shows `availability: out_of_stock`; refusing such variants at add-to-cart/checkout is enforced in P1-6.

### P1-5 Shipping zones & rates
- **Do:** zones, areas (source per D-5), rates editable in admin, `/shipping/areas`, `/shipping/estimate`.
- **Built:** Filament **Delivery → Delivery zones** (districts / police stations, "everywhere else" zone, options per zone) and **Shipping classes**; product shipping class; `ShippingCalculator` (server-only); `GET /shipping/areas`, `POST /shipping/estimate`. Courier booking moves to the Integrations work after P1-7.
- **Acceptance:** no rate hard-coded; inactive zone not offered; free-delivery threshold works when set.
- **Depends on:** P1-1, **D-5**.

### P1-5b Integrations menu (owner request 2026-12-13)
- **Built:** Filament **Integrations** group like the owner's FlowTech admin: Courier providers (Steadfast, Pathao, Carrybee API; RedX, Paperfly, Sundarban, SA Paribahan, other as manual), SMS gateways (BulkSMSBD, Mimsms, Twilio), Email (SMTP, Resend, SendGrid, Amazon SES, Mailchimp), Messaging (WhatsApp, Messenger, Instagram, Telegram), Marketing & tracking (GTM, GA4, Facebook Pixel + CAPI) and Sync logs. Owner only; secrets encrypted with APP_KEY, write-only in the UI, changes logged without values.
- **Built (2026-12-24):** Steadfast courier adapter (`Domain/Shipping/Couriers`): "Book courier" on a packed order and as a bulk action on the Orders list (max 50, each order on its own, failures listed), COD amount = order grand total while unpaid (else 0), tracking code + consignment id saved on the shipment, "Refresh courier status", "Test connection" on the integration, status webhook (see API_CONTRACT §8), every call in Sync logs.
- **Built (2026-12-24):** Pathao adapter (password-grant token cached per credentials, sandbox/live, city/zone matched from district/police station else left to Pathao's address parsing, whole-taka COD, parcel weight setting) and its webhook.
- **Built (2026-12-24):** Carrybee adapter (Client-ID/Secret/Context headers, city/zone from Carrybee's address lookup, item quantity from the order, refuses COD over Carrybee's 100,000 Tk limit instead of capping it) and its webhook. All three D-5 couriers are done.
- **Built (2026-12-25):** courier labels (`/admin/orders/labels/print?orders=REF,…&size=a5`): one label per page, 100×150 mm thermal or A5, Code 128 barcode of the consignment id (else tracking number, else order reference), recipient, COD amount (order total while unpaid, else PAID), item count; "Courier label" on the order page and "Print courier labels" bulk action (max 100).
- **Built (2026-12-25):** SMS order notifications: BulkSMSBD, MiMSMS and Twilio gateways (Send test SMS on each), Integrations → **SMS messages** with an editable message per step (order received / confirmed / shipped / delivered, placeholders `{store} {name} {order} {total} {cod} {courier} {tracking}`), sent after the order step commits, at most once per order + step (`order_notifications`), nothing sent until a provider is switched on, phone masked in Sync logs. Default texts are English; the owner edits them.
- **Built (2026-12-25, Phase 2B):** customer wishlist: heart on every product card and "Add to wishlist" on the product page (guests are sent to sign in and come back), "Your wishlist" on the account page with remove, GA4 `add_to_wishlist`, `/me/wishlist` API, max 200 items.
- **Built (2026-12-25, Phase 2B):** blog: Content → Blog posts in admin (featured image from the media library, author, summary, publish date with scheduling, FAQ, SEO tab, 301 on slug change, activity log); storefront `/blog/`, `/blog/page/N/` and `/blog/{slug}/` with Article, BreadcrumbList and FAQPage data, sitemap entries. Staff add a "Blog" link in Appearance → Menus.
- **Built (2026-12-25, Phase 2B):** order emails: customer email (when given at checkout) on received/confirmed/shipped/delivered, and a new-order alert to the provider's "New order alert to" addresses; sent through the active Integrations → Email provider (SMTP, Resend or SendGrid; Amazon SES through its SMTP credentials); editable subject/text in Integrations → Email messages; Send test email; each order + event once; nothing is sent until a provider is on.
- **Built (2026-12-25, Phase 3 start):** Reports → Sales report (FlowTech "Sale Report"): date range with quick presets (Bangladesh days), order count/value/average, delivered, collected, COD to collect, cancelled, refunded, VAT and delivery totals; sales by day, top products, orders by status, top districts, coupons; CSV export of the orders (phone only for staff with customers.view; spreadsheet-formula safe). Needs `reports.view`. Not profit: the website has no cost prices.
- **Built (2026-12-26, owner request):** product form like FlowTech: main image and gallery as large previews (click opens the media library; Change / Remove under the picture; gallery in a 2-column grid), and a **Specifications** section (titled sections of name/value rows, reorderable, Paste importer for text from websites/Excel). Stored in `products.specification_groups`; shown in the storefront Specifications tab after attribute details.
- **Built (2026-12-27, owner request "Dark /light theme"):** admin: Filament dark mode plus a one-click sun/moon button in the top bar; our custom admin pages use `--bb-*` CSS variables so they follow the mode. Storefront: sun/moon button in the header; dark colours derived from each theme's own colours (`lib/theme.ts` `darkColors`, AA contrast checked) under `html.dark`; Appearance → Design → **Dark mode on the store** = `switch` (default, starts light), `auto` (starts like the device) or `off`. The visitor's choice is kept in localStorage `store-theme`; a small head script applies it before paint.
- **Built (2027-01-02, owner: brand "Mishtuki"):** store renamed from BUBELLE to Mishtuki (STORE_NAME default, release build default, docs). Appearance → Design gains **Logo for dark mode** (`dark_logo_media_id`, API `design.logo_dark`; header and footer swap logos with the mode). The admin top bar and login page show the published store logo (dark-mode logo in dark mode).
- **Next:** email order notifications, OTP at checkout (D-4 allows it once SMS is live) only if the owner asks.

### P1-6 Cart & COD checkout
- **Do:** guest + user cart, merge on login, quote calculation, `POST /orders` with idempotency, stock-status check, snapshots, COD payment record, fraud controls per D-4, order confirmation SMS/email queued.
- **Acceptance:** client-sent prices ignored (tamper test); duplicate submit creates one order; item set out of stock after it was added to cart → `409 item_unavailable`; price change → `409 price_changed`; snapshot unchanged after product edit; placing an order does not change stock status.
- **Depends on:** P1-3, P1-4, P1-5, **D-4, D-12**.
- **Built (2027-01-02):** bKash and Nagad payments (owner: full COD, delivery charge in advance with the courier collecting the rest, or full amount online). Integrations → **Payment gateways** (sandbox/live, keys encrypted, Test connection), checkout choice, order-page "Pay now" retry, server-verified callbacks + reconcile job, partial-paid status, courier COD = amount still due, **Cash collected** records the remainder, Payments section on the admin order page. Needs real sandbox testing with the merchant keys; refunds stay manual.
- **Built:** cart (P1-6a) and order placement (P1-6b): `POST /orders` with encrypted idempotent replay, server re-quote, item/address/delivery snapshots with VAT rate per line, per-phone open-COD-order limit, **Orders → Blocked phones** admin page, guest lookup by access token, purchase-event flag. COD payment rows arrive with the `payments` table (Phase 2 gateways); until then `payment_method = cod` + `payment_status = unpaid` on the order. **Not yet:** confirmation SMS/email (needs a live SMS/email provider adapter).

### P1-7 Order admin workflow
- **Do:** order list/detail in Filament, state machine (D-8) with history, staff notes vs. customer notes, cancel (no stock effect), mark COD collected, shipment + tracking number, printable invoice/packing slip.
- **Acceptance:** illegal transitions rejected; every transition logged with actor; permissions enforced per role.
- **Depends on:** P1-6, **D-8**, D-9 for returns.
- **Built:** `OrderWorkflow` state machine with history and actor, **Orders** list (pending badge, filters, search by reference/phone/name) and order page with Confirm / Processing / Packed / Mark shipped (courier + tracking) / Delivered / Cash collected / Hold / Returned (refused) / Cancel (D-8) / staff note, printable invoice and packing slip (`/admin/orders/{ref}/invoice`, `?type=slip`), customer cancel API. **Built (D-9):** returns after delivery (Orders → Returns: photos, approve/reject, record refund; `orders.delivered_at`; product "Returnable" toggle). Not built: partial COD collection, restock (stock is manual, D-1). Order edits (change items/address after placing) are not built; staff cancel and the customer re-orders.

### P1-8 Theme engine & Appearance admin (backend)
- **Do:** theme manifest loader and registry (reads `frontend/themes/*/theme.json` at build, synced to Laravel), `appearance_versions` with draft/preview/publish/rollback, Filament **Appearance** group: Overview, Themes (activate with keep/apply-preset), Design (colours with WCAG contrast check, fonts, logo, favicon, radius, header/footer/card style), Customise (custom CSS + analytics IDs; custom JS per D-14), Menus (locations, styles, category/page/product/post/custom items, drag-and-drop nesting to 3 levels), Widgets, Sections (library from `THEME_SYSTEM.md` §2.1, reorder, toggle, duplicate, delete, variant, schedule, device visibility), Banners (popup/promo with schedule and frequency). `GET /appearance`, `GET /sections`, revalidation on publish.
- **Acceptance:** nothing goes live until Publish; preview shows the draft only to a signed link; rollback restores the previous version; section settings and menu URLs validated (no `javascript:`); custom CSS Owner-only and sanitised; colours below AA contrast are flagged; every Appearance change is in the activity log; switching theme never deletes content.
- **Depends on:** P1-2, P1-3, **D-14**.
- **Built (P1-8a):** `ThemeRegistry` (backend manifests), Baby theme defaults (original design, WCAG AA), `appearance_versions` with draft / publish / restore / backup, signed preview tokens, contrast warnings, custom CSS validation, `GET /appearance`; Filament **Appearance → Overview, Themes, Design, Customise, Version history**. **Built (P1-8b):** Menus (7 locations, category/product/custom links, 3 levels, resolved URLs) and footer Widgets (text, links, contact, social, payment/delivery icons). **Built (P1-8c):** homepage Sections builder (11 types: hero slider + promo tiles, image banner, dual promo, marquee, product grid [featured/new/sale/category/hand-picked], category showcase, service cards, testimonials, video, rich text, FAQ; enable, style, devices, schedule, reorder, clone), Banners (popup/top bar, schedule, pages, frequency) and `GET /sections`. Deferred: "Today's best deal" with countdown (needs sale end dates on prices), newsletter (needs an email provider), sections on pages other than home.

### P1-9 Storefront on the theme engine + Baby theme
- **Do:** shared token-based UI kit, header/menu/footer/card variants, section components for the whole library, Baby theme package (tokens, variants, preset). Pages: home (sections), category/shop with filters + pagination, product page with variant selector, search, cart drawer + page, checkout, order confirmation/tracking, policy pages, 404. Metadata, canonical, JSON-LD (Product, BreadcrumbList, FAQPage, Organization, WebSite), sitemap, robots. Top intro, bottom content, price table and FAQ accordion on category and product pages.
- **Acceptance:** works at 360 px width; keyboard-only checkout possible; no client-side price logic; cart/checkout/search `noindex`; filter URLs canonicalised; Lighthouse mobile run recorded on staging; structured data matches visible content; FAQ answers are in the server HTML and the accordion works by keyboard; `<script>`, `onclick` and `javascript:` links in admin rich text are stripped (test).
- **Acceptance (theme):** theme CSS variables rendered server-side (no flash of wrong theme); only the active theme's code/fonts shipped; every section renders nothing when empty; marquee respects reduced-motion; countdown only with a real end time.
- **Depends on:** P1-8, P1-3 APIs (UI kit can start after P1-1), P1-6 for checkout, **D-16** for the Baby theme look.
- **Built (P1-9a):** storefront shell on the theme engine: server-rendered theme tokens + custom CSS, top bar, header (classic / centred logo; mega, dropdown or drawer menu; mobile drawer), footer (columns / minimal, all widget types and footer menus), top-bar and popup banners (pages + frequency), product card (soft / compact; VAT-exclusive price, sale and out-of-stock badges), all 11 homepage section types (FAQPage JSON-LD, reduced-motion marquee, privacy-mode video, no autoplay), homepage with WebSite JSON-LD, 404, robots.txt, Appearance draft preview and publish revalidation. **Built (P1-9b):** root-level catalogue URLs via `GET /resolve` (category up to 3 levels, product, 301/302 for old slugs, lower-case redirect, real 404) rendered fully static per URL (`ensureStatic = "navigation"`) so status codes are right on the first crawl; category page (breadcrumb, intro, filters by brand/attributes/price/in-stock, sort, pagination, live price table, bottom text, FAQ); filters/sort/pages load in the browser from `/api/listing/` and keep the category canonical; product page (gallery, variant picker with out-of-stock and impossible combinations, VAT-exclusive price note, key features, specs, care, age guidance, bundle contents, FAQ); Product (one Offer per variant, `valueAddedTaxIncluded: false`, no rating), BreadcrumbList and FAQPage JSON-LD; `/sitemap.xml` from `GET /sitemap`. **Built (P1-9c):** Add to cart on the product page (variant + quantity up to the business-settings limit), header cart count, `/cart/` (change quantity, remove, server totals), `/checkout/` (name, mobile, optional email, District → Police Station with unserved areas disabled, address, delivery options priced by the server, COD, note; idempotent submit; handles price changes, too many open orders, blocked phone, unavailable items), `/order/{reference}/` (status, history, totals, customer cancel while Pending); storefront API routes keep the cart token in an httpOnly cookie and forward the shopper IP so rate limits stay per shopper; marketing popups never show on cart/checkout/order. **Built (P1-9d):** product search: database search (ADR-9) over name, SKU, brand and category where every word must match, relevance sort; header search box with suggestions while typing (keyboard and screen-reader friendly combobox, recent searches kept only in the browser); `/search/` results page (noindex, follow) with sort, in-stock filter, pages and a no-results state with category links; per-IP rate limits. Removed the unbacked "Best selling" sort from category pages (the API never offered it). Not yet: typo tolerance, popular searches (needs search logging, a privacy decision). **Built (P1-9e):** content pages for policies and info (admin **Content → Pages** for Owner, Manager and Content Editor: title, root-level URL sharing the slug namespace, Draft/Published, rich text, FAQ, SEO; renaming leaves a 301; delete frees the URL), `GET /pages/{slug}`, `/resolve` and sitemap include published pages, Appearance → Menus can link a page (drafts drop out of menus), storefront page view with breadcrumb, last-updated date, FAQ and FAQPage JSON-LD; changes logged under `content`. Policy text is written by the store owner (CLAUDE.md: never invent delivery, return or legal rules). **Built (P1-9f):** customer accounts on the storefront: sign in with mobile number or email, create account, forgot/reset password by email, account page (orders newest first with "show older", name and email editing; phone change needs OTP, D-4), sign out; guest cart merges into the account on sign-in; checkout pre-fills from the account and signed-in orders appear in the account; `GET /me/orders`. Next: P1-10 staging (needs D-11), P1-11 tracking.

### P1-10 Staging & release readiness
- **Do:** staging environment, backups + restore test, error monitoring, uptime check, queue worker + scheduler, HTTPS/HSTS/CORS, release checklist from blueprint §22.
- **Acceptance:** `release-readiness` checklist all pass or explicitly accepted by owner; restore test done; no critical/high findings open.
- **Depends on:** P1-1…P1-9, **D-11**.
- **D-11:** cPanel (PHP 8.3, Setup Node.js App with Node 22, MySQL, cron, no Redis). **Built (P1-10a):** `Release build` GitHub Actions workflow (manual run) producing a Laravel package (production dependencies, Filament assets, no `.env`/tests) and a standalone Next.js package (`NEXT_OUTPUT=standalone`, runs as `server.js` under Passenger); `docs/DEPLOY_CPANEL.md` (layout, `.env`, artisan steps, cron, Node app settings, updates, backups and restore test, staging checklist). Still to do: the actual staging install with the owner, error monitoring, uptime check, mail/SMS provider and media storage decisions.

### P1-11 Analytics & marketing tracking
- **Do:** everything in `docs/TRACKING.md`: tracking settings (GTM, GA4, Meta Pixel, Conversions API token, verification codes), GTM and direct modes, shared event builder, the full GA4 e-commerce dataLayer + matching Meta Pixel events, purchase-once guard, server-side Meta Conversions API with de-duplication, Consent Mode support.
- **Acceptance:** every event in TRACKING.md §2 fires with server-sourced values; no personal data in the dataLayer; purchase fires once per order (reload test); browser and server Purchase share `event_id`; tracking scripts never block LCP or break the cart when blocked; token encrypted and never logged.
- **Depends on:** P1-6 (orders), P1-9 (storefront), **D-17, D-18**.
- **Built:** P1-11a browser tracking; P1-11b Meta Conversions API Purchase (de-duplicated, consented orders only) and GA4 refund on cancel/refusal/return refund (TRACKING §3.1).

### 4.1 Phase 2A — one item per theme

Electronics, Clothing, Books, Gadgets, Organic Food: each is a PR with tokens, variants,
preset (sections, menus, widgets), an attribute-set preset for its industry and a preview image.

**Theme checklist (acceptance for every theme):** all section types render in every variant;
header/menu styles work on mobile and keyboard; colour contrast AA; Lighthouse mobile run
recorded and Core Web Vitals targets met on a seeded demo store; visual regression
screenshots approved; no copied third-party branding.

---

## 5. Test strategy

| Layer | Tool (proposed) | Must cover |
|---|---|---|
| Backend unit | Pest | Money, price calculation, state machine |
| Backend feature | Pest + MySQL in CI | every endpoint: success, 422, 401/403, idempotency, out-of-stock item, price tamper |
| Concurrency | Parallel process test | double submit |
| Admin | Pest + Filament testing helpers | role access per resource, destructive confirmations |
| Frontend unit/component | Vitest + Testing Library | variant selector, cart quantity, checkout form validation |
| E2E | Playwright | browse → cart → COD order on mobile viewport; keyboard path |
| SEO | Playwright + validator | title/description/canonical/JSON-LD on key templates |
| Accessibility | axe in Playwright | no serious violations on key pages, for every theme |
| Visual regression | Playwright screenshots | home, category, product, cart per theme and header style |
| Appearance | Pest | draft/publish/rollback, section schema validation, menu depth and URL validation, permissions |

---

## 6. Top 5 next tasks (await approval)

1. Owner answers **D-6, D-10** (schema-blocking) and **D-14, D-15** (theme scope).
2. **P1-1** scaffolding & CI.
3. **P1-2** auth, roles, admin shell.
4. **P1-3** catalog (with attribute sets).
5. **P1-8** theme engine & Appearance admin, in parallel with P1-4…P1-7 where possible.
