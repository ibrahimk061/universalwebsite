---
name: ecommerce-domain
description: Design and implement BUBELLE product catalogue, variants, cart, checkout, coupons, orders, inventory, delivery and payment workflows.
---

# E-commerce Domain Skill

Before coding, write the business rules and edge cases.

Catalogue:
- Distinguish product from purchasable variant.
- Variants own SKU, price and stock.
- Attributes must be reusable and typed/validated.
- Bundles must define whether stock is independent or composed from component items.

Cart and checkout:
- Recalculate every amount on the server.
- Revalidate stock at checkout.
- Define coupon eligibility, expiry, usage limits and stacking rules.
- Snapshot item and pricing details into order lines.
- Make duplicate submit safe.

Inventory:
- Record every stock change in a movement ledger.
- Define reservation, cancellation, refund and return effects on stock.
- Prevent negative stock unless the owner explicitly chooses backorders.
- Keep adjustments auditable.

Orders and payments:
- Separate order, payment and fulfilment statuses.
- Verify payment server-to-server.
- Make callbacks idempotent.
- Define cancellation, partial fulfilment, refund and return paths.

Never invent a business rule. Ask when the rule affects money, stock, customer promises or legal compliance.
