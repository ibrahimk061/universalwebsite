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
- `app/api/preview`, `app/api/revalidate`: Appearance preview and publish hooks (docs/THEME_SYSTEM.md §2.2).

Local run against a local API: set `IMAGE_OPTIMIZATION=false` (the optimiser refuses localhost images).
Checks: `npm run lint`, `npm run typecheck`, `npm test`, `npm run build`. The build works without
the API (pages render a plain shell and refresh within a minute once the API answers).
