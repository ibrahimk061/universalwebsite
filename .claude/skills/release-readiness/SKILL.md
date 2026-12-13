---
name: release-readiness
description: Prepare BUBELLE for staging or production release with deployment, environment, database, backup, monitoring and rollback checks.
---

# Release Readiness Skill

Check:
- Build, lint, type checks and automated tests
- Environment variables and secret management
- Database migrations and rollback strategy
- Backup and restore verification
- Queue workers, scheduler, cache and storage permissions
- HTTPS, cookies, CORS, CSRF and allowed origins
- Payment webhook URLs, signatures and idempotency
- Email/SMS provider configuration
- Logging, error monitoring and uptime monitoring
- Sitemap, robots, canonical and analytics
- Staging smoke tests and rollback plan

Never deploy, migrate production, rotate credentials or perform destructive operations without explicit approval. Produce a release checklist with pass/fail/blocked status.
