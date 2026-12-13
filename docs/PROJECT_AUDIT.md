# BUBELLE — Project Audit (Phase 0 discovery)

**Date:** 2026-12-13
**Audited commit:** `ff0506e` on `main` (merge of PR #1, "add Claude kit")
**Auditor:** Claude Code, following `CLAUDE.md`, `START_HERE_PROMPT.md` and `.claude/skills/*`
**Scope:** whole repository, compared against `BUBELLE_ECOMMERCE_MASTER_BLUEPRINT.md` v1.0

> Facts are marked **[Fact]** and were checked by reading the repository.
> Assumptions and recommendations are marked **[Assumption]** or **[Recommendation]**.
> No application code, dependencies or migrations were changed during this audit.

---

## 0. Scope change (2026-12-13, after the first audit)

The owner widened the goal: the repository becomes a **universal, theme-based e-commerce
platform** (one store per deployment; themes for Baby, Electronics, Clothing, Books,
Gadgets, Organic Food; Appearance admin). BUBELLE is the first store. The blueprint remains
the commerce baseline; its §5 homepage builder and admin navigation are expanded by
`docs/THEME_SYSTEM.md`, and its non-goal "multi-store tenancy" still holds. New open
decisions D-14 to D-16 are in the roadmap.

## 1. Executive summary

The repository is a **planning-only repository**. It contains the product blueprint, the
Claude Code project constitution and nine skills. **There is no application code yet**:
no Laravel backend, no Next.js storefront, no Filament admin, no database schema, no
tests, no CI and no environment examples.

This is a good position to be in: there is nothing to refactor and no legacy schema to
migrate. The main risks are not in code but in **unanswered business rules** that the
schema and checkout depend on (coupon rules, URL
slug policy, address/courier data). These must be decided before Phase 1 migrations are
written, otherwise the database structure will need rework.

Overall status against the blueprint: **Phase 0 (discovery and design) in progress;
Phase 1–4 not started.**

---

## 2. Repository inventory

| Path | Size | What it is | Status |
|---|---|---|---|
| `README.md` | 144 B | Project one-liner and stack | [Fact] Minimal |
| `CLAUDE.md` | 9.9 KB | Engineering constitution: workflow, domain, SEO, security, DoD | [Fact] Complete, consistent with blueprint |
| `BUBELLE_ECOMMERCE_MASTER_BLUEPRINT.md` | 42 KB | Product/UX/architecture baseline v1.0 | [Fact] Complete planning baseline |
| `START_HERE_PROMPT.md` | 1.3 KB | Discovery-task prompt (this audit) | [Fact] |
| `TASK_PROMPTS.md` | 2.3 KB | Reusable prompts per feature type | [Fact] |
| `.claude/skills/` | 9 skills + README | architecture-review, laravel-backend, nextjs-storefront, ecommerce-domain, technical-seo, ui-ux-accessibility, qa-security-review, code-review, release-readiness | [Fact] Valid `SKILL.md` front matter |

Items the discovery prompt asked to inspect, and what was found:

| Item | Found? |
|---|---|
| Frontend (Next.js) project, `package.json` | **No** |
| Backend (Laravel) project, `composer.json` | **No** |
| Filament admin | **No** |
| Framework versions / lockfiles | **No** |
| `.env.example` | **No** |
| Database migrations / schema | **No** |
| Routes / API | **No** |
| Tests | **No** |
| CI (`.github/workflows`) | **No** |
| `.gitignore`, `.editorconfig` | **No** |
| `LICENSE` | **No** |
| `docs/` folder | **No** (created by this audit) |

---

## 3. Blueprint vs. repository gap analysis

| Blueprint area | Blueprint § | Repo status | Notes |
|---|---|---|---|
| Architecture & stack | 2 | Documented only | Decided: Next.js + Laravel + Filament + MySQL + Redis |
| Roles & permissions | 3 | Missing | 8 staff roles proposed; see finding H-6 for a smaller Phase 1 set |
| Storefront IA & pages | 4 | Missing | |
| Homepage section CMS | 5 | Missing | Phase 2 per blueprint |
| Catalog, attributes, variants | 6 | Missing | Bundle stock resolved: manual status (C-2) |
| Cart | 7 | Missing | Guest cart identity and expiry undecided |
| Checkout & orders | 8 | Missing | Resolved: no stock deduction (C-1) |
| Inventory ledger | 9 | Not built (owner decision) | Manual in/out-of-stock status instead |
| Admin (Filament) | 10 | Missing | |
| SEO | 11–12 | Missing | Slug clash resolved: shared slug table (C-3) |
| Search | 13 | Missing | DB search at launch |
| Accounts | 14 | Missing | |
| Marketing / coupons | 15 | Missing | Coupon stacking undecided (H-3) |
| Performance targets | 16 | Documented only | |
| Security | 17 | Documented only | |
| API | 18 | Draft endpoints only | Expanded in `docs/API_CONTRACT.md` |
| DB entities | 19 | Entity list only | Expanded in `docs/ERD.md` |
| Codebase structure | 20 | Not created | Monorepo `frontend/` + `backend/` recommended |
| Test strategy | 22 | Documented only | |

---

## 4. Findings

Severity: **Critical** = blocks correct schema/checkout or risks money/stock loss;
**High** = must be settled before the related Phase 1 module; **Medium** = before launch;
**Low** = hygiene.

### Critical

**C-1. ~~Stock deduction timing for COD orders is undefined.~~ Resolved 2026-12-13:** the owner chose not to track real stock on the website; variants have a manual in/out-of-stock status, so nothing is deducted. This intentionally departs from blueprint §9 and is recorded in `CLAUDE.md` §5. Original finding: [Fact: blueprint §8.6 says
"define stock reservation/deduction timing" but does not define it.]
Options: (a) deduct at order placement, restore on cancel; (b) reserve at placement,
deduct at Confirmed; (c) deduct only at Confirmed (risk of overselling between
placement and confirmation). Affects `inventory`, `stock_movements`, order state machine
and every checkout test. **Owner decision required.**

**C-2. ~~Bundle / gift-set stock model is undefined.~~ Resolved 2026-12-13:** bundles have their own manual status. Original finding: [Fact: blueprint §6.1 and
`ecommerce-domain` skill both say "must define".] Options: (a) bundle has its own
independent stock; (b) bundle stock is computed from component variants and a sale
deducts each component. Affects schema (`bundle_items` table or not) and inventory
logic. **Owner decision required.**

**C-3. ~~Root-level product slugs clash with category slugs.~~ Resolved 2026-12-13:** owner chose root-level URLs for products and pages; one shared `slugs` table with reserved words prevents clashes. Original finding: [Fact: blueprint §2.3/§11.1
puts both `/baby/` (category) and `/premium-cotton-baby-romper/` (product) at root.]
Without a rule, a product and a category can claim the same slug, and reserved paths
(`/shop`, `/blog`, `/cart`, `/account`…) can be shadowed. Options: (a) keep root-level
for both with a single global `slugs`/routing table that enforces uniqueness across
products, categories, pages and reserved words; (b) prefix products, e.g. `/p/{slug}`
or `/product/{slug}`. Option (a) matches the blueprint's SEO intent but needs a shared
uniqueness constraint; option (b) is simpler and safer. **Owner decision required
before the first migration.**

**C-4. COD fraud and refusal controls are undefined.** COD in Bangladesh carries a real
cost when customers refuse delivery (two-way courier fees). Options: phone OTP before
order, manual call-confirmation step (Pending → Confirmed by staff), per-phone order
limits, blocking repeat refusers, partial advance for high-value orders. Affects
checkout flow, SMS provider choice and order statuses. **Owner decision required.**

### High

**H-1. Address data source vs. courier zones is undefined.** [Fact: blueprint §8.2 says
"Division / district / area as supported by the chosen address model".] Options: a
static Bangladesh division → district → upazila/thana dataset maintained by us, or the
area list of the chosen courier (Pathao, Steadfast, RedX etc. each publish their own
area IDs). Delivery charge zones (Dhaka / outside Dhaka) must map onto whichever is
chosen. **Owner decision required; recommend choosing the first courier early.**

**H-2. Bengali language strategy is undefined.** [Fact: blueprint §23 says "English-first
structure; Bengali content support".] Options: (a) separate locale routes `/bn/...`
with `hreflang` and translated fields per entity; (b) English URLs with optional
Bengali text fields shown side by side, no separate indexable locale. Option (a) affects
every content table (translation tables or JSON columns) and every route. **Owner
decision required before catalog schema.**

**H-3. Coupon rules undefined.** Stacking (one coupon per order or several), stacking
with sale prices, per-customer and global usage limits, minimum order value, free
delivery coupons, guest usage (by phone?). Coupons are Phase 2 per blueprint but
`orders` needs discount columns from day one. **Owner decision required before Phase 2.**

**H-4. Order status transitions not defined.** Blueprint §8.5 lists 11 statuses but not
which transitions are allowed or who may perform them. A proposed state machine is in
`docs/ARCHITECTURE.md` §6 for approval.

**H-5. Return/refund policy undefined.** Affects stock restoration (restock vs. damaged),
refund method for COD (bKash/Nagad/manual) and legal policy pages. Policy text must
come from the owner; Claude must not invent it.

**H-6. Eight admin roles are more than Phase 1 needs.** [Recommendation] Start with
four roles built on granular permissions (so the blueprint's eight can be added later
without code changes): see `docs/ARCHITECTURE.md` §8.

**H-7. No repository scaffolding, CI or secret hygiene.** No `.gitignore`,
`.env.example`, CI workflow or branch protection. Must exist before any application
code lands, so that `.env` files and `vendor/`/`node_modules/` are never committed.

### Medium

**M-1. Framework versions not pinned.** [Fact, checked 2026-12-13 via vendor sites]
Current stable lines are Laravel 13, Next.js 16.x and Filament 5. Exact patch versions
and PHP/Node requirements must be confirmed and pinned at scaffold time.

**M-2. Hosting/deployment target unknown.** Blueprint suggests Nginx, separate runtimes
and subdomains, but no provider (VPS, managed, Vercel + VPS, etc.). Affects CI/CD,
Redis availability, image storage/CDN and backups.

**M-3. Brand name not legally verified.** [Fact: blueprint header note] Domain, social
handles and trademark availability in Bangladesh should be checked before launch assets
are produced.

**M-4. Product media storage not chosen.** Local disk vs. S3-compatible object storage +
CDN. Affects upload pipeline and image optimisation.

**M-5. SMS / email provider not chosen.** Needed for order notifications and, if chosen,
COD OTP (C-4).

**M-6. Tax/VAT handling unknown.** Blueprint says "tax configuration if applicable".
Owner/accountant must confirm whether prices are VAT-inclusive.

**M-7. Cart identity and expiry.** Guest cart via random token cookie is recommended;
expiry period (e.g. 30 days) is a business preference to confirm.

### Low

**L-1. README is a one-liner.** Should link docs and explain setup once code exists.

**L-2. No LICENSE / ownership statement.** Private repo; add a proprietary notice if
the code may be shared with contractors.

**L-3. `docs/` naming differs between documents.** Blueprint §20 suggests lowercase
names (`architecture.md`, `api-contract.md`); `START_HERE_PROMPT.md` asks for uppercase
(`ARCHITECTURE.md`). This audit follows `START_HERE_PROMPT.md`. Keep one convention.

---

## 5. Cross-cutting review (planning level)

| Area | Assessment |
|---|---|
| Architecture | Sound. Modular monolith + separate storefront is appropriate for a single-store MVP. |
| Security | Rules are strong on paper (server-side totals, webhook verification, RBAC, rate limits). Needs implementation and tests. |
| SEO | Well thought out; locale strategy (H-2) is the open structural question; slug clash (C-3) resolved. |
| Accessibility | Requirements stated; needs a design-token/component system before pages are built. |
| Performance | Targets defined (LCP ≤ 2.5s, INP ≤ 200ms, CLS ≤ 0.1). Measurement tooling not chosen. |
| Developer experience | No local dev setup yet. Recommend Docker Compose (MySQL, Redis, Mailpit) for parity. |

---

## 6. Decisions needed from the owner (summary)

These are listed with options in `docs/IMPLEMENTATION_ROADMAP.md` §2. None has been
assumed in the documents; where a schema needs a placeholder, it is marked
**PENDING DECISION**.

1. ~~D-1 COD stock deduction timing (C-1)~~ resolved
2. ~~D-2 Bundle / gift-set stock model (C-2)~~ resolved
3. ~~D-3 Product vs. category URL slug policy (C-3)~~ resolved
4. D-4 COD fraud controls (C-4)
5. D-5 Address data source and delivery zones (H-1)
6. D-6 Bengali language strategy (H-2)
7. D-7 Coupon stacking and limits (H-3)
8. D-8 Order status transitions and who may cancel (H-4)
9. D-9 Return and refund policy (H-5)
10. D-10 Phase 1 admin roles (H-6)
11. D-11 Hosting, media storage, SMS provider (M-2, M-4, M-5)
12. D-12 VAT-inclusive pricing (M-6)

---

## 7. Top 5 recommended next tasks

1. **Owner answers D-4 to D-6 and D-10** (critical/high schema decisions). Nothing else blocks.
2. **Scaffold the monorepo** (`backend/` Laravel 13 + Filament 5, `frontend/` Next.js 16,
   `.gitignore`, `.env.example`, Docker Compose, CI running lint/type-check/tests). No
   business code.
3. **Auth, roles and admin shell** with the Phase 1 role set and an activity log.
4. **Catalog module**: categories, brands, attributes, products, variants, images, with
   migrations from `docs/ERD.md`, policies and tests.
5. **Manual stock status** on variants with admin toggle and activity log.

Waiting for approval before starting any of these.
