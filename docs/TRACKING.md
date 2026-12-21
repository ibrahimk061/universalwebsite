# Analytics and Marketing Tracking

**Status:** Browser side built (P1-11a, 2026-12-21): consent banner, GTM/GA4/Pixel loader,
e-commerce events, purchase once. Server side (Meta Conversions API, refund on cancel) is the
next step (P1-11b). Owner requirement 2026-12-13: "must maintain data layer, Google
Analytics, Pixel and all". Applies to every store and every theme. Tracking code lives
in the shared storefront, never inside a theme.

---

## 1. What is supported

| Tool | How it is configured | Loaded by |
|---|---|---|
| **Google Tag Manager** (GTM) | Container ID `GTM-XXXX` | Storefront (recommended main route) |
| **GA4** | Measurement ID `G-XXXX` | Inside GTM, or directly via `gtag.js` if no GTM |
| **Meta Pixel** | Pixel ID | Inside GTM, or directly via `fbq` if no GTM |
| **Meta Conversions API** (server-side) | Pixel ID + access token (secret) | Laravel queue job |
| **TikTok Pixel, Google Ads conversions, Microsoft Clarity, others** | Added as tags in GTM | GTM (no code change needed) |
| Search Console / Meta domain verification | Verification codes | `<meta>` tags in `<head>` |

Settings live in **Integrations → Marketing & tracking** (GTM, GA4, Facebook Pixel + Conversions API; Owner only, secrets encrypted, audit-logged), matching the owner's FlowTech admin (owner request 2026-12-13). Site verification codes stay in Appearance → Customise.
IDs are validated by format. The Conversions API token is stored encrypted, never sent to
the browser and never shown again after saving.

**Two modes, never both for the same tool** (to avoid double counting):

- **GTM mode (recommended):** the site loads only GTM and pushes a clean `dataLayer`.
  GA4, Pixel, TikTok, Ads etc. are tags inside GTM, managed by the marketer.
- **Direct mode:** no GTM; the site loads `gtag.js` and/or `fbq` itself and sends the
  same events. Admin warns if both GTM and a direct ID are filled for the same tool.

---

## 2. dataLayer events (GA4 e-commerce schema)

Every e-commerce push first clears the previous object: `dataLayer.push({ ecommerce: null })`.

| Event | When | Meta Pixel equivalent |
|---|---|---|
| `page_view` | every route change (App Router navigations included) | `PageView` |
| `view_item_list` | category, search, homepage product sections (visible lists) | — |
| `select_item` | product card clicked from a list | — |
| `view_item` | product page shown / variant changed | `ViewContent` |
| `add_to_cart` | item added (after the API confirms) | `AddToCart` |
| `remove_from_cart` | item removed / quantity lowered | — |
| `view_cart` | cart page or drawer opened | — |
| `begin_checkout` | checkout page opened | `InitiateCheckout` |
| `add_shipping_info` | delivery area/method chosen | — |
| `add_payment_info` | payment method chosen (COD now) | `AddPaymentInfo` |
| `purchase` | order confirmation page, **once per order** | `Purchase` |
| `search` | search submitted (`search_term`) | `Search` |
| `view_promotion` / `select_promotion` | banner / promo section seen / clicked | — |
| `sign_up` / `login` | customer account created / signed in | `CompleteRegistration` / — |
| `generate_lead` | newsletter signup | `Lead` |
| `add_to_wishlist` | Phase 2 wishlist | `AddToWishlist` |

**Item object** (one per variant):

```json
{
  "item_id": "BB-RMP-001-PK03",
  "item_name": "Premium Cotton Baby Romper",
  "item_variant": "0–3M / Pink",
  "item_brand": "…",
  "item_category": "Baby",
  "item_category2": "Clothing",
  "item_category3": "Rompers",
  "item_list_name": "Category: Rompers",
  "index": 3,
  "price": 1250.00,
  "discount": 150.00,
  "quantity": 1
}
```

`purchase` adds `transaction_id` (order reference), `value`, `shipping`, `tax`, `coupon`,
`currency` (from store settings, e.g. `BDT`) and `payment_type` (`cod`).

**Rules**
- All prices and totals come from **server data** (API responses), converted from paisa to
  decimal only for tracking. The client never calculates the values it reports.
- **No personal data in the dataLayer or Pixel**: no name, phone, email or address.
- One shared event builder (`frontend/lib/tracking/`) produces both the dataLayer object and
  the Pixel call, so GA4 and Meta always see the same numbers.
- Events fire after the action succeeds (e.g. `add_to_cart` after the API returns 200).

---

## 3. Purchase: once, and matched with the server

- The confirmation page fires `purchase` only if the order has not been tracked yet: the API
  returns `tracking.purchase_sent=false` the first time and records it, so reloads, back
  button and shared links do not fire it again.
- The same `event_id` (order reference) is used for the browser Pixel and the server-side
  **Meta Conversions API** event, so Meta de-duplicates them.
- The Conversions API job sends hashed (SHA-256, normalised) phone/email only, plus IP and
  user agent from the order, from a queue with retries. It never blocks order placement.
- **D-17 (owner, 2026-12-21):** a COD order counts as a purchase when it is placed. If it is
  later cancelled, the server sends a `refund` event (P1-11b, not built yet).
- Built: `GET /appearance` → `tracking: {gtm_id, ga4_id, pixel_id}` (active integrations,
  public IDs only; GA4/Pixel are null while GTM is on). The order page fires `purchase`
  only when `tracking.purchase_sent` is false and the shopper accepted cookies, then calls
  `POST /api/orders/{ref}/purchase-sent/`. Code: `frontend/lib/tracking/`,
  `frontend/components/tracking/`.

---

## 4. Consent and privacy

- Google Consent Mode v2 is supported: tags start in the state set by the store setting.
- **D-18 (owner, 2026-12-21):** a cookie banner is shown whenever a tracking tool is on.
  Nothing (GTM, gtag.js, fbevents.js) loads until the shopper presses Accept; the choice is
  kept in `localStorage` (`tracking-consent`) and can be changed from "Cookie settings" in
  the footer. Declining after accepting reloads the page so the scripts are gone. Events are
  still written to the in-page `dataLayer` array (nothing leaves the browser); after Accept,
  GTM reads them and direct GA4/Pixel get the queued ones.
- The privacy policy must name the tools used (owner supplies the text).

---

## 5. Performance and security

- GTM / gtag / Pixel load with `next/script` `afterInteractive` (never block the LCP image).
- Tracking failures (blocked by ad-blockers, network errors) never break the page or cart.
- Content Security Policy allows only the hosts needed by the enabled tools
  (e.g. `www.googletagmanager.com`, `www.google-analytics.com`, `connect.facebook.net`).
- Cart, checkout and account pages stay `noindex`; tracking does not change that.

---

## 6. Testing (acceptance for the tracking item)

- Unit tests for the event builder: item mapping, decimal conversion, category levels, no PII.
- Playwright: browse → view_item → add_to_cart → begin_checkout → purchase; assert the
  dataLayer sequence and values; reload the confirmation page and assert **no second purchase**.
- Server tests: Conversions API job payload (hashed fields, event_id = order reference),
  retries, token never logged.
- Manual QA before launch: GTM Preview, GA4 DebugView, Meta Events Manager Test Events,
  de-duplication shown as "Deduplicated" for Purchase.
