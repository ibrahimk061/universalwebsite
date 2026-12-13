---
name: laravel-backend
description: Implement or review Laravel API, database, authentication, authorization, validation, commerce logic, queues and tests for BUBELLE.
---

# Laravel Backend Skill

- Inspect Laravel and PHP versions and existing conventions first.
- Keep controllers thin; use Form Requests, Policies, API Resources and focused Actions/Services.
- Organize modules by business capability where the existing project supports it.
- Use migrations, foreign keys, indexes and factories/seeders responsibly.
- Use decimal-safe money handling; never float for money.
- Use transactions and row locking/concurrency controls for checkout and inventory.
- Validate all input server-side and authorize every protected action.
- Never trust client totals, stock, discount or payment state.
- Use idempotency for order/payment operations and verify gateway webhooks.
- Add feature tests for success, validation failure, unauthorized access, duplicate callbacks and stock edge cases.
- Document endpoints, request/response examples and environment variables.
- Do not add packages without checking maintenance, compatibility and security.
