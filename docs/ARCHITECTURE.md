# Universal Store Platform (first store: BUBELLE) — Architecture

**Status:** Proposed (Phase 0). Requires owner approval before Phase 1.
**Baseline:** `BUBELLE_ECOMMERCE_MASTER_BLUEPRINT.md` §2, `CLAUDE.md` §2.

**Scope (owner decision 2026-12-13):** this is a **universal, theme-based e-commerce platform**.
One codebase; each store (BUBELLE, an electronics shop, …) is its own deployment with its own
database, admin and chosen theme. BUBELLE is the first store, on the Baby theme. See `docs/THEME_SYSTEM.md`.

**Owner decision 2026-12-13:** the website does not track real stock quantities. Each variant has a manual `stock_status` (`in_stock` / `out_of_stock`) set by staff. Staff check real stock when confirming each order.

Items marked **PENDING DECISION (D-n)** depend on an owner answer listed in
`docs/IMPLEMENTATION_ROADMAP.md` §2.

---

## 1. System context

```mermaid
flowchart LR
  Customer((Customer<br/>mobile/desktop)) -->|HTTPS| CDN[CDN / Nginx]
  Staff((Staff)) -->|HTTPS + 2FA| AdminHost[admin.bubelle.com]
  CDN --> Next[Next.js storefront<br/>SSR / ISR]
  Next -->|REST /api/v1<br/>server-side fetch| API[Laravel API]
  Customer -.->|cart, checkout XHR<br/>via Next route handlers| Next
  AdminHost --> Filament[Filament admin<br/>same Laravel app]
  API --- Domain[(Laravel domain modules)]
  Filament --- Domain
  Domain --> MySQL[(MySQL)]
  Domain --> Redis[(Redis<br/>cache, queue, rate limit)]
  Domain --> Storage[(Object storage<br/>product media)]
  Storage --> CDN
  Domain -->|queued jobs| SMS[SMS / Email provider]
  Domain -->|Phase 2| Courier[Courier API]
  Gateway[Payment gateway<br/>Phase 2] -->|signed webhook| API
```

**Deployables**

| Unit | Tech | Host (proposed) | Notes |
|---|---|---|---|
| Storefront | Next.js 16 (App Router), React, TypeScript strict, Tailwind | `bubelle.com` | Node runtime; no business rules trusted here |
| API + Admin | Laravel 13 + Filament 5, PHP 8.3+ | `api.bubelle.com`, `admin.bubelle.com` | One Laravel codebase, two entry hosts |
| Worker | Same Laravel codebase, `queue:work` + scheduler | private | Notifications, image processing, cache warmup |
| Data | MySQL 8, Redis | private network only | No public ports |

Exact versions to be pinned at scaffold time (audit M-1). Hosting provider is
**PENDING DECISION (D-11)**.

---

## 2. Repository layout (monorepo)

```text
universalwebsite/
├── backend/            Laravel 13 + Filament 5
│   ├── app/
│   │   ├── Domain/     one folder per module (see §3)
│   │   ├── Http/Controllers/Api/V1/
│   │   ├── Http/Requests/
│   │   ├── Http/Resources/
│   │   ├── Filament/
│   │   └── Policies/
│   ├── database/{migrations,factories,seeders}
│   ├── routes/api.php
│   └── tests/{Feature,Unit}
├── frontend/           Next.js 16
│   ├── app/            route groups: (store), (account), blog
│   ├── components/{ui,layout,product,catalog,cart,checkout,sections,headers,menus,widgets}
│   ├── themes/{baby,electronics,clothing,books,gadgets,organic-food,cosmetics}/  theme packages
│   ├── lib/api/        typed API client (server-only where possible)
│   └── types/          generated from OpenAPI
├── docs/
├── docker-compose.yml  MySQL, Redis, Mailpit for local dev
└── .github/workflows/  backend + frontend CI
```

The blueprint's `Actions/ DTOs/ Services/` folders map to `app/Domain/<Module>/{Actions,Data,Enums,Models,Services}`.
Follow Laravel conventions where they fit better (blueprint §20 allows this).

---

## 3. Backend modules (modular monolith)

| Module | Owns | Depends on |
|---|---|---|
| `Identity` | users, staff, roles/permissions, auth, 2FA | — |
| `Catalog` | categories, brands, attributes, products, variants, media, SEO meta | Identity |
| `Cart` | carts, cart items, price/stock-status validation | Catalog, Promotions |
| `Checkout` | quote calculation, order placement, idempotency | Cart, Shipping, Promotions, Orders |
| `Orders` | orders, items, address snapshot, status history, cancellations | Payments |
| `Payments` | payments, transactions; COD now, gateway adapters later | Orders |
| `Shipping` | zones, rates, areas, shipments, courier adapters | — |
| `Promotions` | coupons, usages (Phase 2) | Catalog |
| `Content` | pages, blog, redirects, FAQs | Catalog |
| `Appearance` | active theme, design tokens, menus + locations, widgets, homepage sections, banners, custom CSS/analytics, draft/publish/versions | Catalog, Content |
| `Customers` | addresses, wishlist, reviews | Identity, Catalog |
| `Audit` | activity log | all |

**Rules**

1. Stock is a manual `stock_status` per variant. Changes are made in Filament by permitted staff and recorded in the activity log. Orders do not change it.
2. Order status changes go only through `Orders\OrderStateMachine`.
3. Money is stored as **integer paisa** (`BIGINT UNSIGNED`, 1 BDT = 100 paisa) and handled with a `Money` value object. No floats. (Blueprint §6.2 allows integer minor units or DECIMAL; integers avoid rounding drift and are simplest across PHP/JS.)
4. Modules talk via service classes and domain events, not by reaching into each other's tables.
5. Nothing store-specific is hard-coded. Store name, logo, contact details, currency, policies and theme come from settings, so the same code runs any store.

---

## 4. Request and data flows

### 4.1 Public catalog page (SEO)

```mermaid
sequenceDiagram
  participant B as Browser
  participant N as Next.js (server)
  participant L as Laravel API
  participant R as Redis
  B->>N: GET /baby/clothing/
  N->>L: GET /api/v1/categories/baby-clothing (ISR, revalidate tag)
  L->>R: cache lookup
  R-->>L: hit / miss → MySQL
  L-->>N: JSON (products, filters, seo)
  N-->>B: HTML with metadata, canonical, JSON-LD
```

On product/price/stock/content change, Laravel fires a queued job that calls a
Next.js revalidation endpoint (shared secret) with cache tags.

### 4.2 Checkout (COD)

```mermaid
sequenceDiagram
  participant B as Browser
  participant N as Next.js route handler
  participant L as Laravel
  participant DB as MySQL
  B->>N: POST checkout (Idempotency-Key)
  N->>L: POST /api/v1/orders (cart token, address, method, key)
  L->>DB: BEGIN
  L->>DB: check each variant is active and in_stock
  L->>L: recompute prices, discount, delivery, total
  L->>DB: INSERT order, items (snapshots), address snapshot, payment(COD, pending)
  L->>DB: COMMIT
  L-->>N: 201 {reference, totals}
  L-)Queue: OrderPlaced → SMS/email
  N-->>B: redirect /order/{reference}
```

Same `Idempotency-Key` + same payload returns the original order (no second order).

---

### 4.3 Appearance (theme) data

Every storefront request needs the store's published appearance (theme id, tokens, header
style, menus, widgets, homepage sections). Next.js fetches `GET /appearance` once per
revalidation, caches it under the tag `appearance`, and Laravel revalidates that tag when
an admin publishes. The active theme's CSS variables are rendered server-side in `<head>`,
so there is no flash of the wrong theme. Preview uses a signed token and bypasses the cache.

## 5. Rendering strategy (storefront)

| Page | Rendering | Index? |
|---|---|---|
| Home, category, product, blog, static pages | Server Components + ISR with tag revalidation | Yes |
| Shop listing with filters | SSR; canonical to unfiltered page except curated landings | Base page only |
| Search | SSR | `noindex` |
| Cart, checkout, account, order confirmation | Dynamic, no public cache | `noindex` |

Language: single-language URLs for now (D-6 default). A `/bn/` locale can be added later without changing existing URLs.
URL shape (owner decision 2026-12-13): products, pages and top-level categories all live
at the root (`/cotton-romper/`, `/about-us/`, `/baby/`). Categories form a tree of at most
**3 levels**, and the category URL is the full path: `/baby/`, `/baby/clothing/`,
`/baby/clothing/rompers/`. Menus are built in Appearance → Menus (max 3 levels; a category item can auto-include its sub-categories). A product's URL
stays at the root whatever category it is in, so moving a product between categories never
changes its URL. One `slugs` table holds every root-level slug so no two can
clash, and system paths (`shop`, `blog`, `cart`, `checkout`, `account`, `search`, `api`,
`bn`, …) are reserved. Next.js resolves a path with `GET /resolve` (see `docs/ERD.md`). Renaming or moving a
category creates 301 redirects for it and every category below it.

### 5.1 SEO content blocks on category and product pages (owner requirement 2026-12-13)

Every category page and product detail page has admin-editable SEO content in fixed slots:

```text
H1 (category / product name)
[Top intro]        short rich text, 1–3 paragraphs, above the product grid / below the buy box
… product grid with filters  |  product gallery, variants, add to cart …
[Price table]      category only, optional: live table of the category's products
                   (name → link, price, in stock / out of stock), built from current data
[Bottom content]   long rich text: H2/H3 sections, paragraphs, lists, tables, internal links
[FAQ]              accordion of question / answer pairs
```

Rules:
- Content is written by the owner/staff in Filament. Claude does not write or invent this copy.
- Rich text is sanitised on save **and** on output with an allow-list: `p, br, h2, h3, h4, strong, em, ul, ol, li, a[href|title], table, thead, tbody, tr, th, td, blockquote`. No scripts, styles, iframes, images-by-URL or event attributes. Links must be relative or `https:`; external links get `rel="noopener"`. (Library, e.g. `symfony/html-sanitizer`, chosen at scaffold.)
- The page's only H1 is the name. Editor headings start at H2.
- All text, including FAQ answers, is in the server-rendered HTML. The accordion only toggles visibility (`<details>`/`<summary>` or a button with `aria-expanded`), so crawlers and screen readers get the full text.
- FAQPage JSON-LD is generated only from the active FAQs shown on that page. Rich-result display is not guaranteed.
- Prices are never typed into rich text as facts that go stale; the price table is generated from live variant prices and stock status. (In the reference screenshot the first table is this kind of live list.)
- Empty slots render nothing.

---

## 6. Order lifecycle (D-8 decided 2026-12-13; built in P1-7)

Three separate status fields on `orders`: `status`, `payment_status`, `fulfilment_status`.

```mermaid
stateDiagram-v2
  [*] --> pending: order placed
  pending --> confirmed: staff confirms (call/OTP)
  pending --> cancelled: customer or staff
  pending --> on_hold
  on_hold --> confirmed
  on_hold --> cancelled
  confirmed --> processing
  processing --> packed
  packed --> shipped: tracking no. recorded
  shipped --> delivered
  shipped --> returned: refused / returned to sender
  confirmed --> cancelled: needs order.cancel_after_confirm
  processing --> cancelled: needs order.cancel_after_confirm
  delivered --> returned: return accepted (policy D-9)
  returned --> refunded: if money was collected
  pending --> failed: payment failed (gateway, Phase 2)
```

- **Cancelling (D-8):** the customer can cancel online only while `pending`. Order & Support staff can cancel `pending` / `on_hold` orders. From `confirmed` until (not including) `shipped`, only holders of `orders.cancel_after_confirm` (Manager, Owner). Shipped orders cannot be cancelled; they are delivered or returned. A reason is required.
- Built transitions (`OrderWorkflow`): pending → confirmed / on_hold / cancelled; on_hold → confirmed / cancelled; confirmed → processing / on_hold / cancelled; processing → packed / cancelled; packed → shipped (courier + tracking number required) / cancelled; shipped → delivered / returned. `delivered → returned` and `returned → refunded` wait for the return policy (D-9).
- Packed/shipped/delivered/returned also set `fulfilment_status`. "Cash collected" sets `payment_status = paid` for the full total, only once shipped or delivered; partial collection waits for D-9.
- Every transition writes `order_status_histories` (from, to, actor, note, timestamp).
- Transitions have no automatic stock effect (stock is a manual status). If staff find an
  item sold out while confirming, they cancel or edit the order and set the variant to
  `out_of_stock`.

`payment_status`: `unpaid → paid → partially_refunded / refunded`; `failed`.
For COD, `paid` is set when the courier/staff records cash collected.

`fulfilment_status`: `unfulfilled → packed → shipped → delivered / returned`.

---

## 7. Stock model

- Each variant has a manual `stock_status`: `in_stock` or `out_of_stock`. No quantities, warehouses, reservations or ledger.
- Storefront shows the status; out-of-stock variants cannot be added to cart or ordered (checked again at checkout).
- Orders, cancellations and returns do not change stock status. Staff confirm real stock by phone before dispatch.
- Bundles / gift sets have their own manual status; `bundle_items` only lists their contents.
- Every status change is in the activity log (who, when, old → new).
- Known trade-off: two customers can order the last physical item; staff resolve this at confirmation.

---

## 8. Admin roles and permissions

Permissions are granular (`spatie/laravel-permission`, to be confirmed at scaffold), so
roles are just bundles of permissions and can be split later without code changes.

**Phase 1 roles (D-10 default, owner may change):**

| Permission group | Owner | Manager | Order & Support | Content Editor |
|---|---|---|---|---|
| Catalog (products, categories, attributes, media) | ✔ | ✔ | view | view |
| Prices & cost price | ✔ | ✔ (no cost) | — | — |
| Stock status (in/out of stock) | ✔ | ✔ | ✔ | — |
| Orders: view, confirm, status updates | ✔ | ✔ | ✔ | — |
| Orders: cancel after confirm, refunds | ✔ | ✔ | — | — |
| Customers | ✔ | ✔ | ✔ | — |
| Content, SEO, redirects | ✔ | ✔ | — | ✔ |
| Appearance: menus, widgets, sections, banners | ✔ | ✔ | — | ✔ |
| Appearance: switch theme, Design, publish | ✔ | ✔ | — | — |
| Appearance: custom CSS / analytics / custom JS | ✔ | — | — | — |
| Delivery zones & rates | ✔ | ✔ | — | — |
| Reports | ✔ | ✔ | — | — |
| Settings, payment secrets | ✔ | — | — | — |
| Staff & roles | ✔ | — | — | — |

The blueprint's eight roles (Store Manager, Catalog Manager, Inventory Manager, Report
Viewer, etc.) can be added later by regrouping the same permissions.

Admin security: 2FA required for Owner and Manager; activity log on price, stock, order,
refund, settings and permission changes; confirmation dialogs on destructive/financial actions.

---

## 9. Security architecture

| Concern | Approach |
|---|---|
| Customer auth | Laravel Sanctum. Storefront calls Laravel from Next.js server; tokens kept in httpOnly cookies set by Next.js, never in localStorage. |
| Guest cart | Random 32-byte token in httpOnly cookie, hashed in DB. |
| Staff auth | Filament session auth on `admin.` host, 2FA, separate guard from customers. |
| Authorization | Policies on every model; Filament resources use the same policies. |
| Input | Form Requests; API Resources for output; `$fillable` whitelists. |
| Rate limits | login, register, OTP, password reset, coupon apply, order create, search. |
| Idempotency | `Idempotency-Key` header on `POST /orders` and payment initiate; stored with request hash and response for 24 h. |
| Webhooks | Signature verification, amount/currency/reference check, unique provider transaction id. |
| Secrets | `.env` only; `.env.example` lists keys without values; CI secret scanning. |
| Uploads | MIME + extension + size allow-list; stored outside web root / object storage; re-encoded images. |
| Headers | HTTPS, HSTS, CSP on storefront, secure cookies, CORS allow-list. |

---

## 10. Caching and performance

- Public catalog/content API responses cached in Redis with tags; invalidated by model events.
- Next.js ISR with tag revalidation; never cache cart/checkout/account.
- Images: responsive sizes (WebP/AVIF) generated on upload by a queued job; served via CDN.
- DB indexes from real query patterns (`docs/ERD.md` §4).
- Measure Core Web Vitals with real-user monitoring after launch.

---

## 11. Architecture decisions (ADR summary)

| # | Decision | Status |
|---|---|---|
| ADR-1 | Modular monolith (Laravel) + separate Next.js storefront; no microservices | Accepted (CLAUDE.md) |
| ADR-2 | Monorepo with `backend/` and `frontend/` | Proposed |
| ADR-3 | Money as integer paisa (BIGINT) with Money value object | Proposed |
| ADR-4 | Separate order / payment / fulfilment statuses with a state machine | Accepted (CLAUDE.md), transitions proposed |
| ADR-5 | Manual in/out-of-stock status per variant; no quantity tracking or ledger | Accepted (owner, 2026-12-13) |
| ADR-6 | Granular permissions, 4 Phase 1 roles | Default (D-10, 2026-12-13) |
| ADR-7 | Storefront talks to Laravel server-to-server; browser never holds API secrets | Proposed |
| ADR-8 | OpenAPI spec is the contract; TS types generated from it | Proposed |
| ADR-9 | MySQL database search at launch; external search only after measurement | Accepted (blueprint §13) |
| ADR-10 | One codebase, one store per deployment (no multi-tenancy) | Accepted (owner D-13, 2026-12-13) |
| ADR-11 | Themes are code packages on one shared, token-based component library; admin only picks/configures them | Proposed (`THEME_SYSTEM.md`) |
| ADR-12 | Appearance changes use draft → preview → publish with version history | Proposed |
