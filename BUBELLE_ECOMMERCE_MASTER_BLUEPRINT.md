# BUBELLE E-commerce Master Blueprint

**Project:** BUBELLE --- Baby, Mother & Kids E-commerce\
**Document type:** Product, UX, technical architecture and
implementation specification\
**Version:** 1.0\
**Status:** Planning baseline\
**Recommended stack:** Next.js + React + TypeScript, Laravel API,
Filament Admin, MySQL, Redis

> **Brand note:** BUBELLE is the current working brand name, not a
> confirmed legally available name. Before launch, verify domain, social
> handles and trademark availability in Bangladesh.

------------------------------------------------------------------------

## 1. Project Vision

Build a professional, mobile-first, SEO-friendly, scalable single-store
e-commerce platform for Baby, Mother and Kids products in Bangladesh.

The platform must allow customers to discover products, select variants,
add products to cart, check out as guests, choose delivery and payment
methods, and track orders. The business owner and staff must be able to
manage products, variants, stock, orders, customers, promotions,
homepage content and SEO from a professional admin panel without
developer assistance for routine work.

### 1.1 Business objectives

-   Launch online first with a single store and one initial warehouse.
-   Support retail sales and Cash on Delivery (COD) at launch.
-   Add supported local payment gateways and courier integrations in a
    later phase.
-   Support product attributes and combinations such as size, colour,
    age group, material and pack size.
-   Build SEO into the architecture, URLs, content model and publishing
    workflow.
-   Keep the architecture ready for future wholesale pricing, additional
    warehouses and mobile app APIs without building those features
    prematurely.

### 1.2 Non-goals for the first release

-   Multi-vendor marketplace.
-   Multi-store tenancy.
-   Complex ERP/accounting.
-   International multi-currency checkout.
-   Subscription commerce.
-   Native mobile apps.
-   Fully automated supplier procurement.

------------------------------------------------------------------------

## 2. Recommended Technology Architecture

### 2.1 Stack

  -----------------------------------------------------------------------
  Layer                   Technology              Responsibility
  ----------------------- ----------------------- -----------------------
  Storefront              Next.js, React,         Customer-facing pages,
                          TypeScript              rendering, SEO and
                                                  interactions

  Styling                 Tailwind CSS            Responsive design
                                                  system

  Backend                 Laravel                 Business rules, API,
                                                  authentication, orders
                                                  and integrations

  Admin                   Filament for Laravel    Catalog, orders, stock,
                                                  content, SEO and
                                                  settings

  Database                MySQL                   Persistent application
                                                  data

  Cache / queues          Redis                   Cache, queue and
                                                  rate-limit support
                                                  where appropriate

  API                     REST / JSON             Storefront-to-backend
                                                  communication

  Images                  Object storage or       Product and banner
                          managed media storage + media
                          CDN                     

  Web server              Nginx                   Reverse proxy and
                                                  application serving

  Monitoring              Error tracking, logs    Production reliability
                          and uptime monitoring   
  -----------------------------------------------------------------------

### 2.2 Responsibility boundaries

**Next.js storefront** - Renders public pages using server rendering,
static generation or revalidation as appropriate. - Fetches public
catalog and content data from Laravel APIs. - Owns customer-facing
layout, navigation, filters, cart interface and checkout UI. - Generates
page metadata and structured data from authoritative backend data. -
Must not contain business-critical pricing, stock, coupon or payment
rules as trusted logic.

**Laravel backend** - Is the source of truth for products, variants,
prices, inventory, orders, customers and payment status. - Validates all
requests and recalculates totals server-side. - Exposes versioned
APIs. - Enforces authorization, validation, rate limits and business
rules. - Processes payment callbacks and courier updates securely.

**Filament admin** - Uses Laravel models, policies, services and
actions. - Provides staff workflows and auditability. - Must not bypass
domain services for critical operations such as stock changes, order
transitions or refunds.

### 2.3 Suggested deployment and routing

Preferred public URLs:

``` text
https://bubelle.com/                  Next.js storefront
https://bubelle.com/shop/             Shop listing
https://bubelle.com/baby/             Category landing page
https://bubelle.com/product-slug/     Product detail page
https://bubelle.com/blog/             Blog

https://admin.bubelle.com/            Filament admin
https://api.bubelle.com/api/v1/       Laravel API
```

A reverse proxy may route the public domain to Next.js and the API/admin
subdomains to Laravel. Configure HTTPS, trusted proxies, CORS, cookie
scope and session security deliberately. Do not expose internal services
or database ports publicly.

### 2.4 Architecture principles

1.  Laravel is the single source of truth for commerce data.
2.  Use a modular monolith in Laravel initially; do not split into
    microservices.
3.  Use API versioning from the beginning: `/api/v1`.
4.  Use service/action classes for critical workflows.
5.  Keep UI components reusable and typed.
6.  Use database transactions for order placement, payment state changes
    and stock movements.
7.  Prefer simple, observable solutions over unnecessary abstraction.
8.  Document API contracts and business rules before parallel
    frontend/backend development.

------------------------------------------------------------------------

## 3. User Roles and Permissions

### Customer roles

-   Guest
-   Registered customer

### Admin staff roles

-   Owner / Super Admin
-   Store Manager
-   Catalog Manager
-   Order Manager
-   Inventory Manager
-   Content & SEO Editor
-   Customer Support
-   Report Viewer

Use role-based access control with least privilege. Example: - Catalog
Manager: products, categories, attributes and media; no payment
settings. - Order Manager: orders and customer service actions; no role
administration. - Inventory Manager: stock adjustments and stock
movement; no payment gateway secrets. - Content Editor: homepage, pages,
blogs and SEO; no order refunds. - Report Viewer: read-only reporting.

Require strong passwords and preferably two-factor authentication for
privileged users. Record sensitive admin actions in an activity log.

------------------------------------------------------------------------

## 4. Storefront Information Architecture

### 4.1 Primary navigation

``` text
Home
Baby
  Baby Clothing
  Feeding
  Baby Care
  Bedding
  Baby Accessories
Mother
  Maternity Essentials
  Nursing Accessories
  Mother Care
Kids
  Kids Clothing
  Toys & Learning
  Kids Accessories
Toys
Gift Sets
New Arrivals
Best Sellers
Offers
Blog
```

Navigation must be configurable in admin and support mobile menus,
nested categories and promotional links.

### 4.2 Required pages

-   Homepage
-   Shop all
-   Category and subcategory landing pages
-   Product detail
-   Search results
-   Cart
-   Checkout
-   Order confirmation
-   Login / registration / password reset
-   Customer account dashboard
-   Address book
-   Order history and order detail
-   Wishlist
-   Blog listing and article
-   About, Contact, FAQ
-   Shipping and delivery policy
-   Return and refund policy
-   Privacy policy
-   Terms and conditions
-   404 page
-   Maintenance / unavailable page

### 4.3 Mobile-first requirements

-   Design and test at narrow mobile widths first.
-   Sticky header should not consume excessive viewport height.
-   Product cards must have readable titles and clear prices.
-   Variant selection must be usable by touch.
-   Cart and checkout controls must be easy to reach.
-   Avoid intrusive popups and excessive animation.
-   Use accessible contrast, keyboard focus and semantic HTML.

------------------------------------------------------------------------

## 5. Homepage Builder --- Section-based CMS

The homepage must be assembled from configurable sections. Admin users
should be able to enable/disable, reorder, edit content and schedule
supported sections without code changes.

### 5.1 Initial section types

1.  Announcement bar
2.  Header and navigation
3.  Hero banner / slider
4.  Shop by category
5.  Featured collection
6.  Best sellers
7.  New arrivals
8.  Promotional image banner
9.  Product carousel
10. Gift collection
11. Brand / trust points
12. Customer reviews
13. Blog / buying guides
14. Newsletter signup
15. Instagram / social gallery (optional)
16. Footer

### 5.2 Common section fields

-   Internal section name
-   Section type
-   Enabled status
-   Display order
-   Section heading and subtitle
-   Desktop image and mobile image
-   Image alt text
-   CTA label and destination URL
-   Product source: manual selection, category, featured, latest or
    best-selling
-   Product limit
-   Background / theme option
-   Start and end schedule (optional)
-   Device visibility (desktop/mobile) only where necessary

### 5.3 Homepage builder rules

-   Validate all image dimensions and file types.
-   Do not allow unsafe HTML from admin content.
-   Provide preview before publishing.
-   Use stable section identifiers.
-   Keep heading hierarchy semantic: one primary H1, section headings as
    H2.
-   Avoid rendering empty sections.
-   Cache published homepage data and invalidate cache after updates.
-   Provide sensible defaults and a fallback homepage if section data is
    unavailable.

------------------------------------------------------------------------

## 6. Catalog and Product Management

### 6.1 Product types

**Simple product:** One purchasable item without selectable variants.\
**Variable product:** Has one or more variant dimensions such as size
and colour.\
**Bundle / gift set:** A curated set of products or components with
defined pricing and stock rules.\
**Future optional type:** Configurable gift box where customers choose
components.

### 6.2 Product fields

  -----------------------------------------------------------------------
  Group                               Fields
  ----------------------------------- -----------------------------------
  Identity                            Name, slug, product code, product
                                      type, brand, category

  Content                             Short description, full
                                      description, key features, care
                                      instructions

  Pricing                             Regular price, sale price, cost
                                      price (admin-only), tax
                                      configuration if applicable

  Catalog                             Status, featured flag, tags,
                                      related products

  Media                               Main image, gallery, alt text,
                                      optional video

  Shipping                            Weight, dimensions, shipping class

  Inventory                           SKU, stock tracking, low-stock
                                      threshold, backorder policy

  SEO                                 Meta title, meta description,
                                      canonical, robots directive, OG
                                      image

  Publishing                          Draft, active, scheduled, archived
  -----------------------------------------------------------------------

Use decimal-safe monetary storage (for example, integer minor units or
DECIMAL with a consistent currency policy); never use floating-point
arithmetic for money. Currency is BDT for the initial store.

### 6.3 Attributes

Attributes are reusable definitions that can be assigned to products.

Examples: - Size: Newborn, 0--3M, 3--6M, 6--9M, 9--12M - Colour: Pink,
Beige, Sage, Blue - Age group: 0--3 months, 3--6 months, 6--12 months,
1--2 years - Material: Cotton, Silicone, Wood - Pack size: 1 piece, 3
pieces, 5 pieces - Gender / fit: only where relevant and appropriate -
Brand - Country of origin - Care instructions

Attribute configuration should include: - Name and slug - Input/display
type: select, swatch, text or numeric - Values and display labels -
Whether it is used for variations - Whether it is filterable - Sort
order - Applicable categories (optional)

Do not create a variation for every descriptive attribute. Only
attributes explicitly marked as variation attributes should generate
purchasable combinations.

### 6.4 Variants

Each purchasable variant must support: - Unique SKU - Selected attribute
values - Price and optional sale price - Stock tracking - Available
quantity - Low-stock threshold - Barcode (optional) - Weight /
dimensions override (optional) - Variant image (optional) - Active /
inactive status

Example:

  Product         Size    Colour   SKU                 Stock
  --------------- ------- -------- ----------------- -------
  Cotton Romper   0--3M   Pink     BB-RMP-001-PK03        10
  Cotton Romper   0--3M   Green    BB-RMP-001-GN03         5
  Cotton Romper   3--6M   Pink     BB-RMP-001-PK36         8

Variant generator must: - Generate combinations from selected variation
attributes. - Allow excluding unavailable combinations. - Detect
duplicate combinations and duplicate SKUs. - Allow bulk edit of price,
SKU and stock. - Warn before generating a very large number of
combinations. - Never silently overwrite existing stock or SKU data.

### 6.5 Product detail page

Required display: - Image gallery with zoom and thumbnails - Product
name and SKU where useful - Price, sale price and discount - Stock
availability - Variant selectors - Quantity selector - Add to cart and
Buy now - Delivery information - Short description and key features -
Full description and specifications - Material / care / age guidance
where applicable - Verified reviews - Related and complementary products

Rules: - Variant must be selected before add-to-cart if required. - The
backend must validate that the selected variant is active and
purchasable. - Do not claim BPA-free, certified, medical-grade or other
safety claims unless supported by supplier documentation. - Show age
suitability and warnings accurately where relevant.

### 6.6 Product listing and filters

Support: - Category and subcategory navigation - Search - Sort: newest,
price ascending, price descending, best-selling, top-rated (where
reliable) - Price range - Relevant attribute filters - Availability
filter - Pagination or a carefully implemented load-more pattern

Only show filters relevant to the current category. Use stable query
parameters. Prevent uncontrolled indexing of every filter combination;
define canonical and robots rules for faceted pages.

------------------------------------------------------------------------

## 7. Cart System

### 7.1 Customer features

-   Add to cart without a full page reload where practical.
-   Mini-cart drawer and full cart page.
-   Increase/decrease quantity.
-   Remove item.
-   Update selected variant where valid.
-   Apply/remove coupon.
-   Show subtotal, discount, delivery estimate and total.
-   Persist guest cart across refreshes.
-   Merge guest cart into customer cart after login.
-   Show unavailable or changed-price items clearly.
-   Suggest related products without blocking checkout.

### 7.2 Cart rules

-   Cart data is not authoritative for final pricing.
-   Recalculate prices, discounts, shipping and stock on the server at
    checkout.
-   Never trust client-submitted unit price or total.
-   Validate quantity limits and active variant status.
-   Define cart expiry and guest-cart identification safely.
-   Do not reserve stock indefinitely just because an item is in a cart.

------------------------------------------------------------------------

## 8. Checkout and Order Processing

### 8.1 Checkout flow

1.  Contact details
2.  Delivery address
3.  Delivery method
4.  Payment method
5.  Order review
6.  Place order
7.  Confirmation page and notification

### 8.2 Required fields

-   Customer name
-   Mobile number
-   Email (optional unless required by a gateway)
-   Division / district / area as supported by the chosen address model
-   Full delivery address
-   Delivery instructions (optional)

Keep guest checkout available. Avoid requiring account creation before
purchase.

### 8.3 Payment methods

Initial: - Cash on Delivery

Later, subject to provider selection and approval: - bKash - Nagad -
Card payment - Other supported local gateway methods

Payment integration requirements: - Use provider sandbox before
production. - Verify callback/webhook signatures. - Verify amount,
currency, merchant reference and transaction state server-side. - Make
callback handling idempotent. - Never store card credentials. - Keep
gateway secrets out of source control and frontend bundles. - Maintain
transaction records and reconciliation status.

### 8.4 Shipping

Configure delivery zones and rates in admin. Initial zones may include
Dhaka and outside Dhaka, but actual rates must be editable rather than
hard-coded.

Support: - Flat or zone-based delivery charges - Free-delivery threshold
(optional) - Shipping method availability - Courier provider integration
(later phase) - Tracking number - Shipment status and delivery
timestamps

### 8.5 Order status model

Suggested statuses: - Pending - Confirmed - Processing - Packed -
Shipped - Delivered - Cancelled - Failed - On hold - Returned - Refunded

Use controlled transitions and record status history with actor,
timestamp and note. Define which transitions are permitted and which
require elevated permission.

### 8.6 Order data integrity

-   Store immutable order-item snapshots: product name, SKU, selected
    variant, unit price, quantity and relevant attributes at purchase
    time.
-   Store address snapshot on the order.
-   Store subtotal, discount, shipping, tax (if applicable) and grand
    total as server-calculated values.
-   Use database transactions for order creation and inventory
    operations.
-   Use idempotency protection to prevent duplicate orders on repeated
    submissions.
-   Define stock reservation/deduction timing and release rules for
    cancellation, payment failure and reservation expiry.
-   Keep payment status separate from fulfilment status.

------------------------------------------------------------------------

## 9. Inventory and Purchasing

### 9.1 Initial inventory features

-   Stock per variant
-   One initial warehouse
-   Stock adjustment with reason
-   Low-stock threshold and alert
-   Stock movement ledger
-   Opening stock
-   Stock received
-   Sale deduction
-   Return/restock
-   Damage/loss adjustment
-   Inventory report

### 9.2 Future-ready purchasing

Later phase: - Supplier records - Purchase orders - Goods received -
Purchase cost history - Supplier returns - Multiple warehouses - Stock
transfers

Do not treat a simple stock number as a complete inventory ledger. Every
adjustment should create a stock movement record with quantity delta,
reason, actor and reference.

------------------------------------------------------------------------

## 10. Admin Panel --- Filament

### 10.1 Navigation

``` text
Dashboard
  Overview
  Sales analytics

Catalog
  Products
  Categories
  Brands
  Attributes
  Attribute values
  Variants
  Reviews
  Media library

Sales
  Orders
  Order status
  Returns and refunds
  Coupons

Inventory
  Stock overview
  Stock adjustments
  Stock movements
  Low stock
  Warehouses
  Suppliers (later)
  Purchase orders (later)

Customers
  Customers
  Addresses
  Customer notes

Content & Marketing
  Homepage builder
  Banners
  Pages
  Blog posts
  Promotions
  Newsletter subscribers

SEO
  SEO metadata
  Redirect manager
  Sitemap controls
  Structured data settings

Delivery & Payments
  Delivery zones
  Shipping rates
  Courier settings
  Payment gateway settings
  Transactions

Reports
  Sales
  Orders
  Products
  Inventory
  Customers
  Profit (based on reliable cost data)

System
  Staff and roles
  Permissions
  Activity logs
  Notifications
  General settings
  Backup status
```

### 10.2 Dashboard widgets

-   Today / week / month sales
-   Order count
-   Pending orders
-   Orders awaiting dispatch
-   Low-stock products
-   Best-selling products
-   Sales trend
-   Order status summary
-   Recent orders
-   Recent customers
-   Payment summary

All dashboard values must be calculated from real records. Avoid
hard-coded demo values in production.

### 10.3 Product form tabs

1.  General
2.  Description
3.  Pricing
4.  Attributes
5.  Variants
6.  Images
7.  Inventory
8.  Shipping
9.  SEO
10. Related products
11. Publishing

### 10.4 Admin productivity

-   Duplicate product
-   Bulk import/export via validated CSV
-   Bulk price update
-   Bulk stock adjustment with audit trail
-   Variant generation
-   Bulk image upload
-   Search and filters
-   Saved table filters where useful
-   Draft and scheduled publishing
-   Confirmation for destructive actions

### 10.5 Audit and permissions

-   Record critical changes to product prices, stock, orders, refunds,
    payment settings and user permissions.
-   Restrict sensitive fields by role.
-   Require confirmation for destructive or financial actions.
-   Never expose API keys or payment secrets in ordinary list/detail
    views.
-   Keep a clear distinction between staff notes and customer-visible
    notes.

------------------------------------------------------------------------

## 11. SEO Specification

SEO must be part of the content and routing architecture, not an
afterthought.

### 11.1 URL rules

Examples:

``` text
/
 /baby/
 /baby/clothing/
 /baby/feeding/
 /mother/
 /kids/
 /toys/
 /gift-sets/
 /premium-cotton-baby-romper/
 /silicone-baby-feeding-set/
 /blog/
 /blog/newborn-shopping-checklist/
```

Rules: - Lowercase, readable, stable slugs. - Avoid unnecessary URL
prefixes. - One canonical URL per indexable page. - Use 301 redirects
when changing published URLs. - Do not expose internal IDs in public
URLs unless there is a strong reason. - Avoid duplicate category paths
for the same product.

### 11.2 Technical SEO checklist

-   [ ] HTTPS and one preferred hostname
-   [ ] Server-rendered or statically generated public content
-   [ ] Unique title and meta description per indexable page
-   [ ] Canonical URLs
-   [ ] XML sitemap index and appropriate child sitemaps
-   [ ] Correct robots.txt
-   [ ] Noindex for cart, checkout, account and internal search pages as
    appropriate
-   [ ] Controlled indexing of faceted filters and sort URLs
-   [ ] Breadcrumbs
-   [ ] Custom 404 and correct HTTP status codes
-   [ ] 301 redirect manager
-   [ ] Mobile usability
-   [ ] Image optimization and descriptive alt text
-   [ ] Internal linking
-   [ ] Google Search Console
-   [ ] Analytics configured with consent/privacy requirements as
    applicable
-   [ ] Core Web Vitals monitoring

### 11.3 Product SEO fields

-   SEO title
-   Meta description
-   Slug
-   Canonical URL override (optional)
-   Robots index/follow controls
-   Open Graph title and description
-   Open Graph image
-   Image alt text
-   Product structured data generated from real product data

### 11.4 Structured data

Use appropriate structured data: - Product - Offer - AggregateRating
only when genuine, visible ratings exist - BreadcrumbList -
Organization - WebSite - Article

Use BDT currency and accurate availability. Validate structured data
with Google's testing tools. Structured data does not guarantee
rich-result display.

### 11.5 Content SEO

-   Unique product descriptions, not copied supplier text.
-   Useful category introductions.
-   Buying guides and parent-focused educational content.
-   Helpful internal links between guides, categories and products.
-   Clear authorship and update dates where relevant.
-   Avoid keyword stuffing and thin near-duplicate pages.

### 11.6 Faceted navigation policy

Create an explicit policy: - Index only useful, curated landing pages. -
Noindex or canonicalize low-value combinations. - Avoid generating
crawlable infinite combinations. - Keep filter state usable for
customers even when not indexable. - Ensure pagination has stable,
crawlable behavior where appropriate.

------------------------------------------------------------------------

## 12. Homepage and Content SEO Controls

Admin must manage: - Homepage SEO title and description - Homepage
social sharing image - Section headings - Banner alt text - Category SEO
content - Blog metadata - Internal links - Redirects - Sitemap inclusion

Do not allow multiple H1 headings simply because multiple homepage
sections use large visual typography. Visual styling and semantic
heading levels must be controlled separately.

------------------------------------------------------------------------

## 13. Search

Search should support: - Product name - SKU - Category - Brand -
Relevant searchable attributes

Requirements: - Debounced search suggestions. - Popular and recent
searches where privacy-safe. - Empty-state suggestions. - Search result
pagination. - Typo tolerance can be added later. - Do not index internal
search result URLs by default. - Admin product search should support SKU
and product name.

A dedicated search engine is not required at launch; use database search
initially and measure before adding external search infrastructure.

------------------------------------------------------------------------

## 14. Customer Account and Retention

Initial: - Register / login - Password reset - Profile - Address book -
Order history - Order detail - Wishlist (Phase 2)

Later: - Loyalty points - Referral programme - Customer groups -
Reorder - Saved carts - Personalised recommendations

Customer data must be access-controlled and used only for legitimate
business and service purposes.

------------------------------------------------------------------------

## 15. Marketing and Integrations

### 15.1 Initial marketing features

-   Coupon codes
-   Sale prices
-   Homepage campaigns
-   Featured products
-   Newsletter signup
-   WhatsApp support link
-   Social sharing metadata
-   Product reviews

### 15.2 Later automation

-   Abandoned-cart reminders
-   SMS/email order notifications
-   Customer segments
-   Repeat-purchase campaigns
-   Loyalty points
-   Product recommendations

### 15.3 Integration selection checklist

Before choosing a payment, SMS or courier provider, confirm: - Official
API documentation - Sandbox environment - Webhook support - Signature
verification - Retry and failure behavior - Settlement/reconciliation
process - Pricing and transaction fees - Support response time -
Data/privacy requirements

Keep integrations behind provider-specific adapters so changing a
provider does not require rewriting the order domain.

------------------------------------------------------------------------

## 16. Performance Requirements

Targets for production testing: - LCP: 2.5 seconds or less at the 75th
percentile where measurable. - INP: 200 ms or less at the 75th
percentile. - CLS: 0.1 or less at the 75th percentile. - Lighthouse
mobile performance target: 90+, treated as a goal rather than a
guarantee.

Implementation: - Optimize and resize images; use modern formats. - Set
image dimensions to reduce layout shift. - Lazy-load below-the-fold
images. - Prioritize the hero/LCP image. - Use pagination for product
lists. - Avoid unnecessary client-side JavaScript. - Cache public
catalog and content responses carefully. - Invalidate cache when
product, price, stock or content changes. - Add database indexes for
common filters and lookups. - Prevent N+1 queries. - Use queues for slow
notifications and media processing. - Monitor real-user performance
after launch.

Never cache customer-specific cart, account or checkout responses
publicly.

------------------------------------------------------------------------

## 17. Security and Reliability

-   Validate all inputs on the server.
-   Enforce authorization through policies and role permissions.
-   Use secure password hashing and session/token practices.
-   Protect against SQL injection, XSS, CSRF and mass assignment.
-   Rate-limit login, search, checkout and sensitive endpoints.
-   Validate uploads by MIME type, size and allowed formats.
-   Keep secrets in environment/secret management, never source control.
-   Verify payment webhooks and make processing idempotent.
-   Use HTTPS everywhere.
-   Restrict admin access and enable 2FA where available.
-   Maintain database backups and test restoration.
-   Keep production errors out of customer responses.
-   Log security-relevant events without logging passwords, tokens or
    payment secrets.
-   Use staging before production deployment.
-   Patch framework and dependencies regularly.

------------------------------------------------------------------------

## 18. API Design

Use `/api/v1` and consistent JSON responses.

Suggested public endpoints:

``` text
GET    /api/v1/homepage
GET    /api/v1/navigation
GET    /api/v1/categories
GET    /api/v1/categories/{slug}
GET    /api/v1/products
GET    /api/v1/products/{slug}
GET    /api/v1/search
GET    /api/v1/shipping/estimate
POST   /api/v1/cart/validate
POST   /api/v1/orders
GET    /api/v1/orders/{public_reference}
POST   /api/v1/payments/{provider}/initiate
POST   /api/v1/payments/{provider}/callback
```

Authenticated customer endpoints:

``` text
GET    /api/v1/me
GET    /api/v1/me/orders
GET    /api/v1/me/orders/{reference}
GET    /api/v1/me/addresses
POST   /api/v1/me/addresses
PUT    /api/v1/me/addresses/{id}
DELETE /api/v1/me/addresses/{id}
```

Admin APIs should be separately protected and are not required to be
consumed by the public storefront. Filament can use Laravel services
directly.

API requirements: - Request validation and documented response
schemas. - Pagination metadata. - Consistent error format. - Rate
limiting. - Authorization. - Idempotency for order/payment operations. -
No trust in client-supplied prices or stock. - OpenAPI documentation
before frontend integration.

------------------------------------------------------------------------

## 19. Suggested Database Entities

This is a planning-level entity list. Final columns, indexes,
constraints and migrations must be reviewed during detailed schema
design.

### Catalog

-   products
-   categories
-   category_product (if products can belong to multiple categories)
-   brands
-   product_images
-   product_tags
-   product_tag

### Attributes and variants

-   attributes
-   attribute_values
-   product_attributes
-   product_variants
-   variant_attribute_values

### Inventory

-   warehouses
-   inventory
-   stock_movements

### Customers

-   users
-   customer_addresses
-   wishlists
-   wishlist_items

### Cart

-   carts
-   cart_items

### Orders

-   orders
-   order_items
-   order_addresses (or immutable address snapshots)
-   order_status_histories

### Payments and delivery

-   payments
-   payment_transactions
-   shipping_zones
-   shipping_rates
-   shipments

### Promotions and reviews

-   coupons
-   coupon_usages
-   product_reviews

### Content and SEO

-   homepage_sections
-   banners (if managed separately)
-   pages
-   blog_posts
-   seo_metadata
-   redirects
-   navigation_menus
-   navigation_items

### Administration

-   roles
-   permissions
-   model_has_roles / related RBAC tables as selected
-   activity_logs
-   settings
-   notifications

### Data integrity notes

-   Unique index on SKU.
-   Unique index on public slug where appropriate.
-   Foreign keys and delete policies.
-   Index product status, category, brand and common filter columns.
-   Use decimal-safe money representation.
-   Use UTC timestamps in storage and display in Bangladesh time.
-   Define soft-delete policy carefully; do not soft-delete financial
    records casually.
-   Keep order snapshots immutable.

------------------------------------------------------------------------

## 20. Recommended Codebase Structure

Monorepo:

``` text
bubelle/
├── frontend/
│   ├── app/
│   │   ├── (store)/
│   │   ├── blog/
│   │   ├── account/
│   │   └── not-found.tsx
│   ├── components/
│   │   ├── layout/
│   │   ├── homepage/
│   │   ├── product/
│   │   ├── catalog/
│   │   ├── cart/
│   │   ├── checkout/
│   │   └── ui/
│   ├── hooks/
│   ├── lib/
│   ├── services/
│   ├── types/
│   └── public/
├── backend/
│   ├── app/
│   │   ├── Actions/
│   │   ├── DTOs/
│   │   ├── Enums/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/
│   │   │   ├── Requests/
│   │   │   └── Resources/
│   │   ├── Models/
│   │   ├── Policies/
│   │   ├── Services/
│   │   └── Filament/
│   ├── database/
│   │   ├── migrations/
│   │   ├── seeders/
│   │   └── factories/
│   ├── routes/
│   └── tests/
├── docs/
│   ├── architecture.md
│   ├── database-schema.md
│   ├── api-contract.md
│   ├── admin-workflows.md
│   ├── seo-checklist.md
│   ├── qa-checklist.md
│   └── deployment.md
└── README.md
```

The exact Laravel and Next.js directory conventions should follow the
selected stable framework versions. Do not create custom folders just to
match this illustration if the framework convention provides a better
fit.

------------------------------------------------------------------------

## 21. Development Phases

### Phase 0 --- Discovery and design

Deliverables: - Confirm business rules and policies. - Finalize
navigation and category taxonomy. - Product/variant examples. - User
flows and wireframes. - Database ERD. - API contract. - Design tokens
and reusable components. - Acceptance criteria.

### Phase 1 --- Core commerce MVP

-   Laravel project and database.
-   Authentication and admin roles.
-   Filament admin shell.
-   Categories, brands, attributes and values.
-   Products and variants.
-   Product images.
-   Inventory and stock movements.
-   Next.js storefront shell.
-   Homepage and category pages.
-   Product detail page.
-   Search and basic filters.
-   Cart.
-   Guest checkout.
-   COD orders.
-   Order admin workflow.
-   Basic SEO and sitemap.

### Phase 2 --- Professional storefront

-   Homepage section builder.
-   Advanced category filters.
-   Wishlist.
-   Coupons.
-   Customer accounts and order history.
-   Payment gateway integration.
-   Courier integration.
-   Reviews.
-   Blog and content management.
-   Advanced SEO fields and redirect manager.
-   Notification templates.

### Phase 3 --- Business operations

-   Suppliers and purchase orders.
-   Enhanced inventory reporting.
-   Sales and product reports.
-   Customer CRM and segmentation.
-   Abandoned cart.
-   Automated SMS/email workflows.
-   Profit reports based on accurate cost records.

### Phase 4 --- Expansion

-   Multiple warehouses.
-   Wholesale/dealer pricing.
-   Loyalty and rewards.
-   Mobile app API.
-   Advanced analytics.
-   Multi-store only if the business model requires it.

------------------------------------------------------------------------

## 22. Testing and Quality Assurance

### Functional tests

-   Product CRUD and publishing.
-   Attribute and variant generation.
-   Unique SKU enforcement.
-   Variant-specific price and stock.
-   Product filtering and sorting.
-   Cart persistence and cart merge.
-   Coupon validation.
-   Shipping calculation.
-   Guest checkout.
-   Order creation and duplicate submission protection.
-   Payment success, failure and callback replay.
-   Cancellation and stock restoration.
-   Admin permissions.
-   Homepage section ordering and visibility.
-   SEO metadata and redirects.

### Non-functional tests

-   Mobile, tablet and desktop layouts.
-   Keyboard navigation and accessibility basics.
-   Performance and Core Web Vitals.
-   Security and authorization.
-   Backup and restore.
-   Error handling and logging.
-   Load testing for key public endpoints.

### Release acceptance checklist

-   [ ] No critical or high-severity bugs open.
-   [ ] Product variants and stock verified.
-   [ ] Order totals recalculated server-side.
-   [ ] Payment callback verified in sandbox.
-   [ ] COD flow tested end-to-end.
-   [ ] Admin permissions tested by role.
-   [ ] SEO metadata unique on key pages.
-   [ ] Sitemap and robots.txt validated.
-   [ ] Structured data validated.
-   [ ] 404 and redirects tested.
-   [ ] Mobile checkout tested on real devices.
-   [ ] Backup restore test completed.
-   [ ] Production secrets secured.
-   [ ] Monitoring and error alerts configured.

------------------------------------------------------------------------

## 23. Initial Configuration Decisions

Recommended defaults, subject to business confirmation:

  Setting             Initial recommendation
  ------------------- -----------------------------------------------------
  Store model         Single store
  Market              Bangladesh
  Currency            BDT
  Timezone            Asia/Dhaka
  Language            English-first structure; Bengali content support
  Checkout            Guest checkout enabled
  Initial payment     COD
  Initial warehouse   One
  Product stock       Variant-level where variants exist
  Product URL         Short, stable slug
  Admin               Filament
  API version         v1
  Rendering           SSR / static generation / revalidation by page type
  Deployment          Separate frontend and backend runtime behind HTTPS

Do not hard-code tax, delivery or return policies. Make relevant
business settings configurable and confirm legal/accounting requirements
before production.

------------------------------------------------------------------------

## 24. Instructions for AI Developer / Claude Code

Treat this document as the product and architecture baseline.

### Mandatory working rules

1.  Inspect the existing repository before changing files.
2.  Do not overwrite or remove existing working code without explaining
    the impact.
3.  Confirm framework versions and compatibility before installing
    packages.
4.  Produce an implementation plan and proposed database ERD first.
5.  Build in phases; do not attempt the entire platform in one
    generation.
6.  Write migrations, models, factories, seeders and tests for each
    module.
7.  Use Laravel Form Requests, Policies, API Resources and
    service/action classes where appropriate.
8.  Use Filament for admin CRUD and workflows, but route critical
    operations through shared business services.
9.  Use TypeScript types for API contracts and frontend domain data.
10. Never trust frontend price, discount, stock or payment status.
11. Never place secrets in frontend code or commit them to Git.
12. Add tests for order placement, stock changes, coupons and payment
    callbacks.
13. Keep public SEO pages renderable without depending on client-only
    JavaScript.
14. Do not generate fake reviews, fake sales numbers or unsupported
    product safety claims.
15. Do not mark a feature complete until it is tested.
16. Maintain documentation as implementation decisions evolve.
17. Ask for clarification when a business rule affects money, stock,
    refunds, delivery or legal policy; do not invent the rule.

### Required deliverables before coding

-   Architecture diagram
-   Database ERD
-   Detailed schema proposal
-   API endpoint contract
-   Product and variant data model
-   Order and inventory lifecycle
-   Admin navigation and permissions matrix
-   Homepage section schema
-   SEO implementation plan
-   Phase 1 task breakdown
-   Test strategy

### Required deliverables after each phase

-   Working code
-   Database migrations
-   Automated tests
-   Setup instructions
-   Environment variable example without secrets
-   API documentation
-   Known limitations
-   Manual QA checklist
-   Updated project status

------------------------------------------------------------------------

## 25. Final Product Standard

The finished platform should be:

-   Professional and trustworthy in visual presentation.
-   Fast and usable on common mobile devices in Bangladesh.
-   SEO-ready with indexable public content and controlled faceted
    navigation.
-   Easy for non-technical staff to manage.
-   Reliable for product variants, pricing, inventory and orders.
-   Secure around customer information and payment processing.
-   Maintainable by developers through documented modules and tests.
-   Expandable without premature microservices or unnecessary
    complexity.

**Core architectural decision:** Next.js + React + TypeScript
storefront, Laravel API and business backend, Filament admin, MySQL
database and Redis for cache/queues where needed.

**Build the foundation carefully, launch the core store, measure actual
usage, and add advanced business features in phases.**
