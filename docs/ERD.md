# Universal Store Platform — Entity Relationship Design

**Status:** Proposed (Phase 0).
**Owner decision 2026-12-13:** the website does not track real stock quantities. Each variant has a manual `stock_status` (`in_stock` / `out_of_stock`) set by staff. Staff check real stock when confirming each order. There are no inventory, warehouse or stock-movement tables.

**Scope (owner decision 2026-12-13):** this is a **universal, theme-based e-commerce platform**.
One codebase; each store (BUBELLE, an electronics shop, …) is its own deployment with its own
database, admin and chosen theme. BUBELLE is the first store, on the Baby theme. See `docs/THEME_SYSTEM.md`.
Each deployment has one database, so no table carries a `store_id`.

Columns marked **PENDING D-n** wait for an owner decision
(`docs/IMPLEMENTATION_ROADMAP.md` §2). No migrations exist yet.

**Conventions**

- `id` = `BIGINT UNSIGNED` auto-increment PK. Public-facing order references use a separate non-guessable `reference` (e.g. `BB-7K3Q9M`).
- Money = `BIGINT UNSIGNED` in **paisa** (`*_amount`, `*_price`). Store currency comes from settings (BDT for BUBELLE) and is stored on each order.
- Timestamps in UTC (`created_at`, `updated_at`). Display in Asia/Dhaka.
- Soft deletes only on catalog/content tables. **Never** on orders, order items, payments.
- All FKs explicit. `ON DELETE RESTRICT` unless stated.

---

## 1. Phase 1 core ER diagram

```mermaid
erDiagram
  categories ||--o{ categories : "parent"
  categories ||--o{ category_product : ""
  products ||--o{ category_product : ""
  brands ||--o{ products : ""
  products ||--o{ product_images : ""
  products ||--o{ product_variants : "has"
  products ||--o{ product_attributes : "uses"
  attributes ||--o{ product_attributes : ""
  attributes ||--o{ attribute_values : ""
  product_variants ||--o{ variant_attribute_values : ""
  attribute_values ||--o{ variant_attribute_values : ""
  products ||--o{ bundle_items : "bundle contents"
  product_variants ||--o{ bundle_items : "component"

  users ||--o{ customer_addresses : ""
  users ||--o{ carts : ""
  carts ||--o{ cart_items : ""
  product_variants ||--o{ cart_items : ""

  users ||--o{ orders : "optional (guest)"
  orders ||--|{ order_items : ""
  product_variants ||--o{ order_items : "nullable ref"
  orders ||--|| order_addresses : "snapshot"
  orders ||--o{ order_status_histories : ""
  orders ||--o{ payments : ""
  payments ||--o{ payment_transactions : ""
  orders ||--o{ shipments : ""
  shipments ||--o{ courier_events : ""
  shipping_zones ||--o{ shipping_zone_regions : ""
  shipping_zones ||--o{ shipping_methods : ""
  shipping_methods ||--o{ shipping_method_class_costs : ""
  shipping_classes ||--o{ shipping_method_class_costs : ""
  shipping_classes ||--o{ products : ""

  slugs }o--|| products : "polymorphic"
  slugs }o--|| categories : ""
  slugs }o--|| pages : ""
  redirects
  seo_metadata }o--|| products : "polymorphic"
  faqs }o--|| products : "polymorphic"
  faqs }o--|| categories : ""
  activity_log }o--|| users : "causer"
  appearance_versions ||--o{ menus : ""
  menus ||--o{ menu_items : ""
  menu_items ||--o{ menu_items : "parent"
  appearance_versions ||--o{ sections : ""
  appearance_versions ||--o{ widgets : ""
  appearance_versions ||--o{ banners : ""
  idempotency_keys
  settings
```

Phase 2 tables (coupons, coupon_usages, product_reviews, wishlists, wishlist_items,
blog_posts, newsletter_subscribers) are in §5. Appearance tables (menus, sections, widgets, banners) are Phase 1, in §2.

---

## 2. Table definitions — Phase 1

### Catalog

**categories** — `id`, `parent_id` FK nullable, `name`, `slug`, `depth` TINYINT (1–3), `path` VARCHAR UNIQUE (full URL path, e.g. `baby/clothing/rompers`, rebuilt when a parent is renamed or moved), `intro_html` TEXT nullable (top SEO text, sanitised), `bottom_content_html` MEDIUMTEXT nullable (bottom SEO text, sanitised), `show_price_table` BOOL default false, `image_path`, `image_alt`, `sort_order` INT, `attribute_set_id` FK nullable (added with attribute sets in P1-3b), `is_active` BOOL, timestamps. No soft delete: a category can be deleted only when it has no sub-categories (and, later, no products); its root slug is freed and redirects pointing to it are removed so old URLs 404 instead of redirecting to a 404.
UNIQUE(`parent_id`, `slug`). **Maximum 3 levels** (owner decision 2026-12-13): category → sub-category → child category. A 4th level is rejected in validation, and so is moving a category if that would push any descendant past level 3. Level-1 slugs are also registered in `slugs`.

**brands** — `id`, `name`, `slug` UNIQUE (filter links, not a root URL), `logo_path`, `is_active`, `sort_order`, timestamps.

**products** — `id`, `type` (`simple`,`variable`,`bundle`; fixed after creation), `name`, `slug` UNIQUE (also claimed in `slugs`), `product_code` UNIQUE (upper-case; base for generated SKUs), `brand_id` FK NULL ON DELETE, `primary_category_id` FK RESTRICT (breadcrumb/canonical; always one of the product's categories), `attribute_set_id` FK nullable, `short_description`, `intro_html`, `description_html`, `bottom_content_html` (all sanitised), `key_features` JSON, `care_instructions`, `age_guidance`, `status` (`draft`,`active`,`archived`; scheduled publishing later), `is_featured`, `tax_class` (unused placeholder, superseded by `vat_rate_id`), `vat_rate_id` FK nullable RESTRICT (null = store default VAT rate), `shipping_class_id` FK nullable, `weight_grams`, `length_mm`,`width_mm`,`height_mm`, `min_price` / `max_price` BIGINT paisa (current price of active variants, recomputed on every variant change), timestamps. No hard delete from admin: products are archived (orders will reference them). Publishing requires a category and at least one active variant.

> A **simple** product still gets exactly one `product_variants` row. This keeps cart,
> stock status and order logic identical for every product type.

**category_product** — `category_id`, `product_id`, PK(both).

**media_folders** — `id`, `parent_id` FK RESTRICT nullable, `name`, `path` (display, e.g. "Products / Baby clothing"), UNIQUE(`parent_id`,`name`); max 4 levels; logical only (moving never moves files, so URLs stay stable). **media** — `id`, `folder_id` FK NULL ON DELETE, `disk`, `path` UNIQUE (`media/YYYY/MM/…`), `original_name`, `mime_type` (jpeg/png/webp only, checked from file content), `size_bytes`, `width`, `height`, `alt_text` (default), `uploaded_by`, timestamps. Owner request 2026-12-13: product images are picked from this folder-based media library. Owner request 2026-12-21: every admin image field (logo/favicon, sections, banners, category image, brand logo) is picked from the library through one shared picker (`App\Filament\Support\MediaPicker`). Appearance documents store the media id; `categories.image_path` and `brands.logo_path` store the media file path, and a media item used there cannot be deleted. Migration `2026_12_21_200000` registered the category/brand images uploaded before this as media items (files untouched).

- `products.specification_groups` JSON (built 2026-12-26): `[{ title, rows: [{ name, value }] }]`, max 20 sections × 60 rows, plain text.

**product_images** — `id`, `product_id` FK CASCADE, `media_id` FK RESTRICT (an image in use cannot be deleted), `variant_id` FK NULL ON DELETE, `alt_text` nullable (override; falls back to the media alt, then the product name), `sort_order` (first = main image), timestamps.

**attributes** — `id`, `name`, `slug` UNIQUE, `display_type` ENUM(`select`,`swatch`,`text`,`number`), `is_variation` BOOL, `is_filterable` BOOL, `sort_order`, timestamps.

**attribute_values** — `id`, `attribute_id` FK CASCADE, `label`, `slug`, `swatch_hex` nullable (`#RRGGBB`), `sort_order`, timestamps; UNIQUE(`attribute_id`,`slug`). Variant links will use FK RESTRICT so a value in use cannot be deleted.

**product_attributes** — `product_id`, `attribute_id`, `is_variation` BOOL, `sort_order`; PK(`product_id`,`attribute_id`). Says which attributes a product uses and which of them generate variants.

**product_attribute_values** — `product_id`, `attribute_value_id`, PK(both). Values of descriptive (non-variation) attributes, e.g. Material: Cotton. Variation values live on the variants instead.

**product_variants** — `id`, `product_id` FK CASCADE, `sku` UNIQUE (upper-case), `barcode` nullable, `regular_price` BIGINT paisa (> 0), `sale_price` nullable (0 < sale < regular; CHECK constraint on MySQL), `cost_price` nullable (hidden; needs `prices.view_cost`), `stock_status` (`in_stock`/`out_of_stock`, manual), `weight_grams` nullable, `is_active`, `combination_hash` CHAR(64) (sha256 of sorted value ids), `sort_order`, timestamps. `image_id` arrives with product images (P1-3d). `sale_starts_at`, `sale_ends_at` nullable UTC timestamps, indexed (scheduled sales, owner decision 2026-12-20): the sale price applies only inside the window; no start = on now, no end = until removed; dates need a sale price, end > start, and `prices.manage`. `products.min_price/max_price` are refreshed every minute by the scheduler when a window opens or closes; carts and checkout always price live. SKU, price, cost and stock-status changes are written to the activity log (`catalog`).
UNIQUE(`product_id`,`combination_hash`) prevents duplicate combinations.
CHECK(`sale_price` IS NULL OR `sale_price` < `regular_price`).

**variant_attribute_values** — `variant_id` FK CASCADE, `attribute_value_id` FK RESTRICT, PK(both).

**bundle_items** — `id`, `bundle_product_id` FK CASCADE, `component_variant_id` FK RESTRICT, `quantity` 1–99, `sort_order`; a bundle cannot contain itself or another bundle. Lists what is inside a gift set (shown on the product page and snapshotted on orders). A bundle's availability is its own manual `stock_status`; it is not computed from components.

### Reviews (built, owner decision 2026-12-21)

**product_reviews** — `id`, `product_id` FK CASCADE, `user_id` FK CASCADE (customer), `order_item_id` FK nullable SET NULL (the delivered order line that verifies the purchase), `rating` TINYINT 1–5, `title` VARCHAR(100) nullable, `body` TEXT (plain text, tags stripped), `status` (`pending`/`approved`/`rejected`), `moderated_by` FK users nullable, `moderated_at`, timestamps. UNIQUE (`user_id`, `product_id`): one review per customer per product. Only a customer whose signed-in order containing the product has status `delivered` may review; every review starts `pending` and is shown only after staff with `reviews.manage` approve it. Staff never edit the text. **products.reviews_count** / **products.rating_avg** (DECIMAL(3,2), null when none) cache approved reviews and are recomputed on every moderation. Moderation is logged (`reviews`).

### Stock status

No inventory tables. `product_variants.stock_status` is the only stock data. Changes are
recorded in `activity_log` (who, when, old → new). If quantity tracking is needed later,
`warehouses`, `inventory` and `stock_movements` tables can be added without changing
existing tables.

### Customers and identity

**users** — standard Laravel users + `phone` UNIQUE nullable (BD mobile, E.164), `phone_verified_at`, `email` nullable UNIQUE (customers may register by phone only), `is_staff` BOOL, `is_active` BOOL, `app_authentication_*` (staff 2FA). Customers and staff share the table (decided at P1-2): staff use the admin session; customers use Sanctum tokens with the `customer` ability. **personal_access_tokens** — Sanctum, tokens expire (default 30 days), pruned daily.

**roles / permissions / model_has_roles / …** — from `spatie/laravel-permission` (to be confirmed).

**customer_addresses** — `id`, `user_id` FK CASCADE, `label`, `recipient_name`, `phone`, `division`, `district`, `area`, `area_id` nullable (PENDING D-5), `address_line`, `landmark`, `is_default`, timestamps.

### Cart

**carts** — `id`, `user_id` FK nullable UNIQUE (one cart per customer), `token_hash` CHAR(64) UNIQUE nullable (guest; SHA-256 of X-Cart-Token), `expires_at` (guest: 30 days after last change; pruned daily), timestamps. `coupon_code` comes with coupons (Phase 2).

**cart_items** — `id`, `cart_id` FK CASCADE, `product_variant_id` FK CASCADE, `quantity` SMALLINT (≤ Business settings max), `added_unit_price` BIGINT (for "price changed" notice only, never trusted), timestamps; UNIQUE(`cart_id`,`product_variant_id`).

### Orders

**orders** (built in P1-6b) — `id`, `reference` UNIQUE (`{STORE_ORDER_PREFIX}-XXXXXX`, unambiguous letters/digits), `access_token_hash` (sha256 of the guest lookup token), `user_id` FK nullable SET NULL, `customer_name`, `customer_phone` (E.164), `customer_email` nullable, `status`, `payment_status`, `fulfilment_status` (strings backed by enums, see ARCHITECTURE §6), `payment_method` (`cod` for now), `currency` CHAR(3), `subtotal_amount`, `discount_amount`, `vat_amount`, `shipping_amount`, `grand_total_amount` (BIGINT paisa), `shipping_method_id` FK nullable SET NULL + `shipping_method_title` / `shipping_zone_name` snapshots, `customer_note`, `staff_note`, `ip_address`, `user_agent`, `placed_at`, `confirmed_at`, `cancelled_at`, `cancel_reason`, `purchase_tracked_at` (browser purchase event sent), timestamps. `coupon_code` arrives with coupons (D-7).
Indexes: UNIQUE(`reference`), (`status`,`placed_at`), (`customer_phone`), (`user_id`).

**order_items** (immutable after insert) — `id`, `order_id` FK CASCADE, `product_id` / `product_variant_id` nullable FK SET NULL, `product_name`, `variant_label` (e.g. "0–3M / Pink"), `sku`, `attributes` JSON (attribute name → value), `unit_price_amount`, `quantity`, `discount_amount`, `vat_rate_bp` (rate snapshot, D-12), `vat_amount`, `line_total_amount` (before VAT), `bundle_components` JSON nullable (`[{sku,name,quantity}]`).

**order_addresses** — `order_id` PK/FK, `recipient_name`, `phone`, `district`, `police_station`, `address_line`, `landmark` (district/police station from the D-5 list).

**order_status_histories** — `id`, `order_id` FK, `field` (`status`,`payment_status`,`fulfilment_status`), `from`, `to`, `actor_id` nullable, `note`, `created_at`. Append-only.

**idempotency_keys** — `key_hash` CHAR(64) PK (sha256 of scope + key), `scope`, `request_hash`, `response_code`, `response_body` (encrypted; may hold the order access token), `resource_id`, `expires_at` (24 h, pruned daily).

**blocked_phones** (D-4) — `id`, `phone` UNIQUE (E.164), `reason`, `blocked_by` FK users SET NULL, timestamps. Changes logged in the `orders` activity log.

### Payments and delivery

**payments** (built 2027-01-02, bKash/Nagad) — `id`, `order_id` FK CASCADE, `gateway` (`bkash`,`nagad`,`cash`), `purpose` (`advance` = delivery charge, `full`, `collection` = cash the courier/staff collected), `amount` (paisa), `currency` CHAR(3), `status` (`initiated`,`pending`,`paid`,`failed`,`cancelled`), `gateway_payment_id` (bKash paymentID / Nagad payment reference), `gateway_trx_id`, `payer_account` (masked), `return_url` (encrypted), `failure_reason`, `gateway_response` JSON (the gateway's answer, no credentials), `recorded_by` FK users SET NULL (staff for cash), `paid_at`, timestamps. UNIQUE(`gateway`,`gateway_payment_id`); index (`status`,`created_at`) for the reconcile job. A row becomes `paid` only after the server asked the gateway (bKash execute/query, Nagad verify) and the amount and invoice/order id match; settling locks the row, so a repeated callback changes nothing.

`orders` gained `payment_plan` (`cod`,`advance`,`full`) and `paid_amount` (paisa, sum of paid payments); `payment_status` adds `partially_paid`. The courier COD amount is `grand_total − paid_amount`. Refunds of online payments are still recorded by staff (returns flow); no gateway refund API yet.

Delivery follows the owner's FlowTech store (D-5, 2026-12-13). Amounts are paisa.

**shipping_zones** — `id`, `name` (e.g. Inside Dhaka), `is_catch_all` BOOL ("everywhere else", at most one), `is_active`, `sort_order`, timestamps.

**shipping_zone_regions** — `id`, `shipping_zone_id` FK cascade, `district`, `police_station` ('' = whole district), timestamps. UNIQUE(`district`,`police_station`): an area belongs to one zone. District / police station names come from `backend/resources/data/bd_geo.php` (64 districts).

**shipping_methods** — `id`, `shipping_zone_id` FK cascade, `type` (`flat_rate`,`free_shipping`,`local_pickup`), `title`, `calculation` (`order`,`class`), `cost`, `no_class_cost`, `min_order_amount` nullable (free delivery threshold), `is_active`, `sort_order`, timestamps. Changes logged (`shipping` log).

**shipping_classes** — `id`, `name`, `slug` UNIQUE, `description`. `products.shipping_class_id` FK nullable (null on delete).

**shipping_method_class_costs** — `id`, `shipping_method_id` FK cascade, `shipping_class_id` FK cascade, `cost`. UNIQUE(method, class).

**shipments** (built in P1-7) — `id`, `order_id` FK CASCADE, `courier` (`steadfast`,`pathao`,`carrybee`,`custom`), `tracking_number`, `status` (`shipped`,`delivered`,`returned`), `cod_collected_amount` nullable (paisa), `created_by` FK users, `shipped_at`, `delivered_at`, timestamps. Courier API bookings (D-5, built 2026-12-24) add `consignment_id` (indexed with `courier`), `courier_status` (the courier's own word, e.g. `in_review`, `delivered`, `cancelled`), `courier_status_at`, `courier_charge_amount` (paisa, as reported).

**courier_events** (built 2026-12-24) — `id`, `shipment_id` FK nullable SET NULL (null = webhook for an unknown consignment, kept for audit), `courier`, `source` (`booking`,`webhook`,`refresh`), `consignment_id`, `invoice`, `notification_type`, `status`, `message`, `cod_amount`/`delivery_charge` (paisa), `fingerprint` UNIQUE (sha256 of the event; replays are ignored), `event_at` (courier time, UTC), timestamps.

**sms_templates** (built 2026-12-25) — `id`, `event` UNIQUE (`order_received`, `order_confirmed`, `order_shipped`, `order_delivered`), `is_enabled`, `body` (≤480, placeholders), timestamps. Seeded with default English texts.

**email_templates** (built 2026-12-25) — `id`, `event` UNIQUE (the four customer events plus `staff_new_order`), `is_enabled`, `subject` (≤191), `body` TEXT (≤2000, plain text with the SMS placeholders), timestamps. Seeded with default English texts. Order items, totals and the address are added by the email layout.

**order_notifications** (built 2026-12-25) — `id`, `order_id` FK CASCADE, `event`, `channel` (`sms`, `email`), `provider`, `status` (`sending`,`sent`,`failed`), `error`, timestamps; UNIQUE (`order_id`,`event`,`channel`) so a message is sent at most once.

**wishlist_items** (built 2026-12-25) — `id`, `user_id` FK CASCADE, `product_id` FK CASCADE, `created_at`; UNIQUE (`user_id`,`product_id`). Max 200 per customer (service rule).

### Tax and business settings

**vat_rates** — `id`, `name`, `rate_bp` (basis points, 1500 = 15.00%), `is_default` (exactly one active default), `is_active`, `sort_order`, timestamps. Prices are VAT-exclusive; VAT = round-half-up(line amount × rate_bp / 10000) per line, added at checkout and snapshotted on order items (D-12, 2026-12-13). Changes logged (`tax`).

**business_settings** — `id`, `key` UNIQUE, `value` JSON, timestamps. Keys: `max_qty_per_line` (default 5), `max_open_cod_orders_per_phone` (default 3, D-4). Changes logged (`settings`).

### SEO, content, admin

**slugs** — `slug` PK, `sluggable_type`, `sluggable_id`. Single namespace for root-level URLs plus a reserved-word list (`shop`, `blog`, `cart`, `checkout`, `account`, `search`, `api`, `bn`, …). Holds products, pages and top-level categories (owner decision 2026-12-13: root-level URLs). Subcategory slugs are unique within their parent. Written in the same transaction as the owning row.

**redirects** — `id`, `from_path` UNIQUE, `to_path`, `status_code` (301/302), `hits`, timestamps. Auto-created on slug change, for the item and every descendant. Chains are collapsed (A→B then B→C stores A→C and B→C), and a redirect is removed when its `from_path` becomes a live URL again.

**seo_metadata** — polymorphic, one row per owner: `seoable_type`, `seoable_id`, `meta_title`, `meta_description`, `robots`, `og_title`, `og_description`, `og_image_path`. Canonical URLs are computed from the live path, not stored, so they cannot go stale. Morph types use short names (`category`, later `product`, `page`).

**faqs** — `id`, `faqable_type`, `faqable_id` (polymorphic: category, product, page), `question` VARCHAR(255), `answer_html` TEXT (sanitised), `sort_order`, `is_active`, timestamps. Index (`faqable_type`,`faqable_id`,`sort_order`). Used for the FAQ accordion and FAQPage JSON-LD.

**pages** — `id`, `title` VARCHAR(191), `slug` VARCHAR(120) UNIQUE (also claimed in `slugs`, morph `page`), `body_html` LONGTEXT (sanitised), `status` (`draft`/`published`, indexed), timestamps; SEO via `seo_metadata`, FAQ via `faqs` (built, P1-9e). Policy pages (shipping, returns, privacy, terms) live here; **text supplied by the owner (D-9).**

**activity_log** — from `spatie/laravel-activitylog` (to be confirmed): causer, subject, event, old/new properties.

**settings** — `key` PK, `value` JSON, `updated_by`. Store name, logo, currency, support phone, WhatsApp link, COD limits, etc. (never hard-coded).

**attribute_sets** (`id`, `name`, `slug` UNIQUE) / **attribute_set_items** (`attribute_set_id` FK CASCADE, `attribute_id` FK CASCADE, `show_on_card`, `show_in_specs`, `sort_order`; UNIQUE(set, attribute)) — named groups of attributes per kind of product (e.g. Book: Author, Publisher, ISBN; Food: Weight, Origin, Best-before). `categories.attribute_set_id` FK NULL ON DELETE; product forms show the set's attributes.

### Appearance (themes) — Phase 1

Themes themselves are code (`frontend/themes/*`); the database stores only the store's choices.

**appearance_versions** — `id`, `status` ENUM(`draft`,`published`,`archived`), `theme_id` VARCHAR (e.g. `baby`), `design` JSON (colour tokens, fonts, radius, button/header/footer/card styles; validated against the theme manifest), `custom_css` TEXT nullable, `analytics` JSON (GA4/GTM/Pixel IDs), `published_by` FK users, `published_at`, timestamps. Exactly one `published` and at most one `draft`; last 10 archived kept for rollback.

**menus** — `id`, `appearance_version_id` FK CASCADE, `location` ENUM(`top_bar`,`primary`,`header_cta`,`footer_1`,`footer_2`,`footer_3`,`mobile`), `name`, `style` (from theme: `dropdown`/`mega`/`drawer`…), `is_active`.

**menu_items** — `id`, `menu_id` FK CASCADE, `parent_id` FK nullable (max depth 3), `type` ENUM(`category`,`page`,`product`,`post`,`custom`), `target_id` nullable, `label` nullable (defaults to target name), `url` nullable (custom only; relative or https), `include_children` BOOL (category: auto-add its sub-categories), `open_in_new_tab`, `sort_order`. Target links are resolved at publish/render, so a renamed category keeps working.

**sections** — `id`, `appearance_version_id` FK CASCADE, `page_key` VARCHAR default `home` (other pages later), `type` (e.g. `hero_slider_promo`, `featured_products`, `faq`), `variant` (e.g. `default`, `compact`), `name` (internal), `settings` JSON (validated per type schema), `is_enabled`, `sort_order`, `visible_on` ENUM(`all`,`desktop`,`mobile`), `starts_at`/`ends_at` nullable.

**widgets** — `id`, `appearance_version_id` FK CASCADE, `area` ENUM(`footer_1`…`footer_4`,`sidebar_shop`,`sidebar_blog`), `type` (`rich_text`,`links`,`contact`,`social`,`payment_icons`,`newsletter`,`app_badges`), `title`, `settings` JSON, `sort_order`, `is_enabled`.

**banners** — `id`, `appearance_version_id` FK CASCADE, `kind` ENUM(`popup`,`promo_bar`,`inline`), `image_desktop_path`, `image_mobile_path`, `alt_text`, `link_url`, `show_on` JSON (pages/categories), `frequency` (e.g. once per day), `starts_at`/`ends_at`, `is_enabled`.

Publishing copies the draft rows into a new `published` version in one transaction, so the
live site never reads half-edited data.

---

## 3. Bengali / translation (D-6 default: English site, Bengali later)

Base text columns (`name`, `slug`, descriptions, SEO fields) hold the store's default
language. If a full Bengali locale is wanted later, add one polymorphic table
`translations` (`translatable_type`, `translatable_id`, `locale`, `field`, `value`;
UNIQUE on all but `value`) plus `/bn/` routes and `hreflang`. Existing tables do not
change. All text columns are `utf8mb4` so Bengali text already works in any field.

---

## 4. Key indexes (initial, revise from real queries)

| Table | Index | Query |
|---|---|---|
| products | (`status`, `publish_at`) | listing |
| products | (`brand_id`), (`primary_category_id`) | filters |
| products | (`min_price`) | sort by price |
| products | FULLTEXT(`name`, `short_description`) | DB search |
| product_variants | UNIQUE(`sku`) | SKU search, admin |
| variant_attribute_values | (`attribute_value_id`) | attribute filter |
| product_variants | (`product_id`, `is_active`, `stock_status`) | availability filter |
| orders | UNIQUE(`reference`); (`status`,`placed_at`); (`customer_phone`) | admin, tracking, fraud check |

---

## 5. Phase 2+ tables (outline)

- **coupons** (built, D-7) — `code` UNIQUE (upper case), `description`, `type` (`percent`/`fixed`), `value` (whole percent, or paisa), `scope` (`all`/`categories`/`products`), `min_order_amount`, `max_discount_amount` nullable, `free_shipping`, `applies_to_sale_items`, `usage_limit`, `per_customer_limit` (by phone), `starts_at`, `ends_at`, `is_active`. One coupon per order (not stackable).
- **coupon_targets** — `coupon_id` FK CASCADE, `target_type` (`category`/`product`), `target_id`; UNIQUE(coupon_id, target_type, target_id). Categories include their subcategories.
- **coupon_redemptions** — `coupon_id` FK RESTRICT, `order_id` FK UNIQUE CASCADE, `user_id` nullable, `phone`, `discount_amount`; INDEX(coupon_id, phone). Cancelled orders don't count towards limits.
- `carts.coupon_code` and `orders.coupon_code` (snapshot); `order_items.discount_amount` holds each line's share.
- **return_requests** (built, D-9) — `reference` UNIQUE (`{order ref}-R{n}`), `order_id` FK CASCADE, `user_id` nullable SET NULL, `status` (requested/approved/rejected/refunded), `reason`, `details`, `items_amount` (paisa, paid incl. VAT after coupon share), `delivery_refundable`, `staff_note`, `rejection_reason`, `decided_by`/`decided_at`, `refund_amount`, `refund_method` (bkash/nagad/bank/cash), `refund_reference`, `refunded_by`/`refunded_at`, timestamps.
- **return_request_items** — `return_request_id` FK CASCADE, `order_item_id` FK, `quantity`, `amount`; UNIQUE(return_request_id, order_item_id).
- **return_request_photos** — `return_request_id` FK CASCADE, `path` (private `local` disk, `returns/{id}/…`), `mime`, `size`.
- `products.is_returnable` (default true) and `orders.delivered_at` (set by the workflow; backfilled from status history).
- **product_reviews** — product_id, user_id, order_item_id (verified purchase), rating 1–5, body, status (moderation).
- **wishlists / wishlist_items**.
- **blog_posts** (built 2026-12-25) — `title`, `slug` UNIQUE (URL `/blog/{slug}/`, own namespace; `page` reserved), `excerpt`, `body_html`, `image_path` (media library), `image_alt`, `author_name`, `status` draft|published, `published_at` (future = scheduled), INDEX(status, published_at). FAQs and SEO via the `faqs` / `seo_metadata` morphs (`blog_post`). Renames add a 301 in `redirects` (`blog/old` → `blog/new`).
- **newsletter_subscribers**. (Homepage sections and menus moved to Phase 1 under Appearance.)
- **suppliers, purchase_orders, goods_receipts** (Phase 3).

### Product links, tags and SEO fields (2026-12-22)
- `product_links` (product_id → products, linked_product_id → products, type `upsell|cross_sell|related|fbt`, sort_order; unique per product/type/linked product). Managed by `ProductMerchandising::syncLinks` (no self-links, max 20 per type). Frequently bought together uses normal prices; no extra discount.
- `product_tags` (name, unique slug) + pivot `product_product_tag`. Internal grouping only; tags have no public pages.
- `seo_metadata` gains `focus_keyphrase`, `keyphrase_synonyms` (json), `meta_keywords` (json), `canonical_url`, `cornerstone` (editor-only flag: stricter text-length check in the SEO suite).
