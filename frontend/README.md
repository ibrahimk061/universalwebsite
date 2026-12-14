# Frontend (Next.js storefront)

See the root `README.md` for setup and `.env.example` for configuration.

- `lib/api/client.ts`: server-only API access; `lib/api/types.ts`: response shapes.
- `lib/appearance.ts`: cached reads of `GET /appearance` and `GET /sections` (`'use cache'`, tag
  `appearance`, refreshed every minute or at once via `POST /api/revalidate/`).
- `lib/theme.ts`: Appearance design tokens → CSS variables; `lib/fonts.ts`: self-hosted fonts.
- `components/layout`: top bar, header, menus, footer, banners, preview bar.
- `components/sections`: one renderer for every homepage section type; `components/product`: product card.
- `app/[...path]`: every root-level catalogue URL (category / product / old URL → 301 / 404), static per URL.
- `lib/catalog.ts`: cached catalogue reads; `lib/listing.ts`: filter/sort/page URL state; `lib/variants.ts`: variant picker rules.
- `components/catalog`: category page, filters, pagination, client listing (`/api/listing/`); `components/product`: product page.
- Cart and checkout (P1-9c): `lib/shop.ts` is the server-only bridge (cart cookie, secret, shopper IP, same-origin
  checks) used by `app/api/cart/*` and `app/api/orders/*`; `lib/cart-client.ts` is the browser side.
  Pages: `components/cart` (add to cart, badge, `/cart/`), `components/checkout` (`/checkout/`, COD only),
  `components/order` (`/order/{reference}/?t=…`, status and customer cancel while Pending). All noindex.
- Search (P1-9d): `components/search/SearchBox` (header combobox, suggestions from `/api/search/suggest/`, recent searches in localStorage), `app/search` + `components/search/SearchResults` (results from `/api/search/`), `lib/search.ts` URL state.
- Content pages (P1-9e): `/page-slug/` resolves to `components/content/ContentPageView` through `app/[...path]` (`lib/catalog.ts` `getPage`, cache tag `pages`).
- Accounts (P1-9f): `app/api/auth/*`, `app/api/me/*` (token in the httpOnly `auth` cookie via `lib/shop.ts`), pages `app/login|register|forgot-password|reset-password|account`, `components/account/*`, `lib/account-client.ts` (safe `next` redirects, password rule).
- `app/api/preview`, `app/api/revalidate`: Appearance preview and publish hooks (docs/THEME_SYSTEM.md §2.2).

Local run against a local API: set `IMAGE_OPTIMIZATION=false` (the optimiser refuses localhost images).
Checks: `npm run lint`, `npm run typecheck`, `npm test`, `npm run build`. The build works without
the API (pages render a plain shell and refresh within a minute once the API answers).

Release builds for cPanel / plain Node hosting: `NEXT_OUTPUT=standalone npm run build` produces `.next/standalone/server.js` (copy `.next/static` into it). The `Release build` GitHub workflow does this; see `docs/DEPLOY_CPANEL.md`.
