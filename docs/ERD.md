# BUBELLE — Entity Relationship Design

**Status:** Proposed (Phase 0). Columns marked **PENDING D-n** wait for an owner decision
(`docs/IMPLEMENTATION_ROADMAP.md` §2). No migrations exist yet.

**Conventions**

- `id` = `BIGINT UNSIGNED` auto-increment PK. Public-facing order references use a separate non-guessable `reference` (e.g. `BB-7K3Q9M`).
- Money = `BIGINT UNSIGNED` in **paisa** (`*_amount`, `*_price`). Currency fixed to BDT, stored on orders for future-proofing.
- Timestamps in UTC (`created_at`, `updated_at`). Display in Asia/Dhaka.
- Soft deletes only on catalog/content tables. **Never** on orders, order items, payments, stock movements.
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
  product_variants ||--o{ inventory : ""
  warehouses ||--o{ inventory : ""
  product_variants ||--o{ stock_movements : ""
  warehouses ||--o{ stock_movements : ""
  users ||--o{ stock_movements : "actor"
  products ||--o{ bundle_items : "bundle (PENDING D-2)"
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
  shipping_zones ||--o{ shipping_rates : ""
  shipping_zones ||--o{ shipping_areas : ""

  slugs }o--|| products : "polymorphic (PENDING D-3)"
  slugs }o--|| categories : ""
  slugs }o--|| pages : ""
  redirects
  seo_metadata }o--|| products : "polymorphic"
  activity_log }o--|| users : "causer"
  idempotency_keys
  settings
```

Phase 2 tables (coupons, coupon_usages, product_reviews, wishlists, wishlist_items,
homepage_sections, blog_posts, navigation_menus/items) are in §5.

---

## 2. Table definitions — Phase 1

### Catalog

**categories** — `id`, `parent_id` FK nullable, `name`, `slug` UNIQUE, `description` TEXT, `image_path`, `sort_order` INT, `is_active` BOOL, `deleted_at`, timestamps.
Depth limited to 3 levels in validation.

**brands** — `id`, `name`, `slug` UNIQUE, `logo_path`, `is_active`, `deleted_at`, timestamps.

**products** — `id`, `type` ENUM(`simple`,`variable`,`bundle`), `name`, `slug` UNIQUE, `product_code` UNIQUE, `brand_id` FK nullable, `primary_category_id` FK (for breadcrumb/canonical), `short_description`, `description` (sanitised HTML), `key_features` JSON, `care_instructions`, `age_guidance`, `status` ENUM(`draft`,`active`,`scheduled`,`archived`), `publish_at` nullable, `is_featured`, `tax_class` nullable (PENDING D-12), `weight_grams`, `length_mm`,`width_mm`,`height_mm`, `min_price` / `max_price` BIGINT (denormalised from active variants for listing/sort), `deleted_at`, timestamps.

> A **simple** product still gets exactly one `product_variants` row. This keeps cart,
> stock and order logic identical for every product type.

**category_product** — `category_id`, `product_id`, PK(both).

**product_images** — `id`, `product_id` FK CASCADE, `variant_id` FK nullable, `path`, `alt_text`, `width`, `height`, `sort_order`, timestamps.

**attributes** — `id`, `name`, `slug` UNIQUE, `display_type` ENUM(`select`,`swatch`,`text`,`number`), `is_variation` BOOL, `is_filterable` BOOL, `sort_order`, timestamps.

**attribute_values** — `id`, `attribute_id` FK CASCADE, `value`, `slug`, `label`, `swatch_hex` nullable, `sort_order`; UNIQUE(`attribute_id`,`slug`).

**product_attributes** — `product_id`, `attribute_id`, `is_variation` BOOL, `sort_order`; PK(`product_id`,`attribute_id`). Says which attributes a product uses and which of them generate variants.

**product_attribute_values** — `product_id`, `attribute_value_id`, PK(both). Values of descriptive (non-variation) attributes, e.g. Material: Cotton. Variation values live on the variants instead.

**product_variants** — `id`, `product_id` FK CASCADE, `sku` UNIQUE, `barcode` nullable, `regular_price` BIGINT, `sale_price` BIGINT nullable, `sale_starts_at`/`sale_ends_at` nullable, `cost_price` BIGINT nullable (admin-only, hidden from API), `track_stock` BOOL default true, `allow_backorder` BOOL default false, `low_stock_threshold` INT, `weight_grams` nullable, `image_id` FK nullable, `is_active`, `combination_hash` CHAR(64), timestamps.
UNIQUE(`product_id`,`combination_hash`) prevents duplicate combinations.
CHECK(`sale_price` IS NULL OR `sale_price` < `regular_price`).

**variant_attribute_values** — `variant_id`, `attribute_value_id`, PK(both).

**bundle_items** — `id`, `bundle_product_id` FK, `component_variant_id` FK, `quantity` INT. **Only created if D-2 = composed stock.**

### Inventory

**warehouses** — `id`, `name`, `code` UNIQUE, `is_default`, `address`, timestamps.

**inventory** — `id`, `variant_id` FK, `warehouse_id` FK, `on_hand` INT, `reserved` INT default 0, `updated_at`; UNIQUE(`variant_id`,`warehouse_id`); CHECK(`on_hand` >= 0 AND `reserved` >= 0).

**stock_movements** (append-only) — `id`, `variant_id` FK, `warehouse_id` FK, `type` ENUM(`opening`,`received`,`sale`,`reservation`,`release`,`cancel_restore`,`return_restock`,`damage`,`adjustment`), `quantity_delta` INT (signed), `on_hand_after` INT, `reserved_after` INT, `reason` VARCHAR, `reference_type`/`reference_id` nullable (order, adjustment batch), `actor_id` FK users nullable (null = system), `created_at`.
Index (`variant_id`,`created_at`).

### Customers and identity

**users** — standard Laravel users + `phone` UNIQUE nullable (BD format, E.164), `phone_verified_at`, `is_staff` BOOL, `two_factor_*`. Customers and staff share the table with separate guards/roles. **Alternative:** separate `admins` table; decide at scaffold (lean: shared table + `is_staff` + permissions).

**roles / permissions / model_has_roles / …** — from `spatie/laravel-permission` (to be confirmed).

**customer_addresses** — `id`, `user_id` FK CASCADE, `label`, `recipient_name`, `phone`, `division`, `district`, `area`, `area_id` nullable (PENDING D-5), `address_line`, `landmark`, `is_default`, timestamps.

### Cart

**carts** — `id`, `user_id` FK nullable, `token_hash` CHAR(64) UNIQUE nullable (guest), `coupon_code` nullable (Phase 2), `expires_at`, timestamps.

**cart_items** — `id`, `cart_id` FK CASCADE, `variant_id` FK, `quantity` INT, `added_unit_price` BIGINT (for "price changed" notice only, never trusted), timestamps; UNIQUE(`cart_id`,`variant_id`).

### Orders

**orders** — `id`, `reference` UNIQUE, `user_id` FK nullable, `customer_name`, `customer_phone`, `customer_email` nullable, `status` ENUM (see ARCHITECTURE §6), `payment_status` ENUM, `fulfilment_status` ENUM, `currency` CHAR(3) default 'BDT', `subtotal_amount`, `discount_amount`, `shipping_amount`, `tax_amount`, `grand_total_amount`, `coupon_code` nullable, `payment_method` ENUM(`cod`, …), `shipping_zone_id` FK, `customer_note`, `staff_note`, `ip_address`, `user_agent`, `placed_at`, `confirmed_at`, `cancelled_at`, `cancel_reason`, timestamps.
Indexes: (`status`,`placed_at`), (`customer_phone`), (`user_id`).

**order_items** (immutable after insert) — `id`, `order_id` FK, `product_id` nullable FK SET NULL, `variant_id` nullable FK SET NULL, `product_name`, `variant_label` (e.g. "0–3M / Pink"), `sku`, `attributes` JSON, `unit_price_amount`, `quantity`, `discount_amount`, `line_total_amount`, `bundle_components` JSON nullable.

**order_addresses** — `order_id` PK/FK, `recipient_name`, `phone`, `division`, `district`, `area`, `area_id`, `address_line`, `landmark`.

**order_status_histories** — `id`, `order_id` FK, `field` ENUM(`status`,`payment_status`,`fulfilment_status`), `from`, `to`, `actor_id` nullable, `note`, `created_at`.

**idempotency_keys** — `key` CHAR(64) PK, `scope`, `request_hash`, `response_code`, `response_body` JSON, `resource_id`, `expires_at`.

### Payments and delivery

**payments** — `id`, `order_id` FK, `method` (`cod`, …), `amount`, `status` ENUM(`pending`,`paid`,`failed`,`refunded`,`partially_refunded`), `collected_at`, `collected_by` nullable, timestamps.

**payment_transactions** — `id`, `payment_id` FK, `provider`, `provider_txn_id` UNIQUE nullable, `type` (`charge`,`refund`,`callback`), `amount`, `status`, `payload` JSON (secrets stripped), `signature_valid` BOOL, `created_at`. (Used from Phase 2 gateways; table created in Phase 1.)

**shipping_zones** — `id`, `name` (e.g. Inside Dhaka, Outside Dhaka), `is_active`, timestamps.

**shipping_areas** — `id`, `zone_id` FK, `division`, `district`, `area`, `courier_area_ref` nullable. **Data source PENDING D-5.**

**shipping_rates** — `id`, `zone_id` FK, `name`, `base_amount`, `per_kg_amount` nullable, `free_over_amount` nullable, `min_days`, `max_days`, `is_active`.

**shipments** — `id`, `order_id` FK, `courier` nullable, `tracking_number`, `status`, `shipped_at`, `delivered_at`, `cod_collected_amount` nullable, timestamps.

### SEO, content, admin

**slugs** — `slug` PK, `sluggable_type`, `sluggable_id`. Single namespace for root-level URLs plus a reserved-word list (`shop`, `blog`, `cart`, `checkout`, `account`, `search`, `api`, `bn`, …). **Only if D-3 = root-level product slugs.**

**redirects** — `id`, `from_path` UNIQUE, `to_path`, `status_code` (301/302), `hits`, timestamps. Auto-created on slug change.

**seo_metadata** — polymorphic: `seoable_type`, `seoable_id`, `meta_title`, `meta_description`, `canonical_url`, `robots`, `og_title`, `og_description`, `og_image_path`.

**pages** — `id`, `title`, `slug`, `body` (sanitised), `status`, timestamps. Policy pages (shipping, returns, privacy, terms) live here; **text supplied by the owner (D-9).**

**activity_log** — from `spatie/laravel-activitylog` (to be confirmed): causer, subject, event, old/new properties.

**settings** — `key` PK, `value` JSON, `updated_by`. Store name, support phone, WhatsApp link, COD limits, etc.

---

## 3. Bengali / translation impact (PENDING D-6)

If D-6 = separate Bengali locale, translatable columns (`name`, `slug`, descriptions,
SEO fields) move to JSON columns per locale (`spatie/laravel-translatable`) or
`*_translations` tables. This changes nearly every catalog/content table, so D-6 must
be answered before the catalog migration.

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
| inventory | UNIQUE(`variant_id`,`warehouse_id`) | stock lock |
| orders | UNIQUE(`reference`); (`status`,`placed_at`); (`customer_phone`) | admin, tracking, fraud check |

---

## 5. Phase 2+ tables (outline)

- **coupons** — code UNIQUE, type (percent/fixed/free_shipping), value, min_order_amount, max_discount_amount, starts_at, ends_at, usage_limit, per_customer_limit, stackable — **rules PENDING D-7**.
- **coupon_usages** — coupon_id, order_id, user_id/phone, discount_amount.
- **product_reviews** — product_id, user_id, order_item_id (verified purchase), rating 1–5, body, status (moderation).
- **wishlists / wishlist_items**.
- **homepage_sections** — type, name, is_enabled, sort_order, settings JSON (validated per type), starts_at, ends_at.
- **navigation_menus / navigation_items**, **blog_posts**, **newsletter_subscribers**.
- **suppliers, purchase_orders, goods_receipts** (Phase 3).
