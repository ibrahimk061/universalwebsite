# Reusable expert prompts for BUBELLE

## 1. Before implementing a feature
Use the `architecture-review` and relevant implementation skill. Inspect the code first. Write acceptance criteria, data/API impact, edge cases, test plan and a small implementation plan. Do not code until the plan is clear.

## 2. Build a product/variant module
Use `laravel-backend`, `ecommerce-domain` and `nextjs-storefront` as relevant. Support simple, variable and bundle products; reusable attributes; variant SKU, price, stock and images; validation; filters; admin workflow; API contract; tests. Do not assume bundle stock behaviour—ask if not defined.

## 3. Build cart and checkout
Use `ecommerce-domain`, `laravel-backend`, `nextjs-storefront` and `qa-security-review`. Server-authoritative pricing, stock revalidation, safe coupon calculation, delivery calculation, idempotent order creation, transaction-safe inventory and order-item snapshots are mandatory.

## 4. Build homepage sections
Use `ui-ux-accessibility`, `nextjs-storefront` and `technical-seo`. Create configurable section types with visibility, ordering, content, scheduling and responsive presentation. Include sensible defaults, preview, validation and fallback states. Avoid building a page-builder framework more complex than the business needs.

## 5. SEO audit
Use `technical-seo`. Audit representative homepage, category, product and blog pages. Check rendering, metadata, canonical, sitemap, robots, schema, internal links, image alt, filter URLs and Core Web Vitals. Return prioritized fixes with file references.

## 6. Pre-release review
Use `qa-security-review`, `code-review` and `release-readiness`. Do not deploy. Return reproducible findings, severity, test evidence, blocked items and a release checklist.

## 7. Fix a bug
Reproduce it first. Identify root cause. Add a regression test. Make the smallest safe fix. Run relevant tests and inspect the diff. Do not hide the issue with a workaround unless explicitly justified.

## 8. Refactor legacy code
Map existing behaviour before changing it. Preserve routes, API contracts, data and permissions unless the task explicitly changes them. Add characterization tests first when practical. Refactor in small steps and compare behaviour.
