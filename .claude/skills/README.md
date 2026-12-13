# BUBELLE Claude Code Skills

These project skills provide focused playbooks. Keep `CLAUDE.md` as the source of project-wide rules.

## Included skills
- `architecture-review`: architecture decisions and module boundaries
- `laravel-backend`: Laravel API and backend implementation
- `nextjs-storefront`: Next.js storefront
- `ecommerce-domain`: catalogue, cart, checkout, orders and stock
- `technical-seo`: technical SEO and structured data
- `ui-ux-accessibility`: design quality and accessibility
- `qa-security-review`: QA and security checks
- `code-review`: focused diff review
- `release-readiness`: staging/production preparation

Claude Code can discover project skills under `.claude/skills/<skill-name>/SKILL.md`.

## Setup
1. Extract this kit into the root of the BUBELLE repository.
2. Put `CLAUDE.md` beside `composer.json` / `package.json` (or at the repository root).
3. Keep `BUBELLE_ECOMMERCE_MASTER_BLUEPRINT.md` in the root, if available.
4. Open Claude Code from the repository root.
5. Start with the prompt in `START_HERE_PROMPT.md`.

Do not overwrite an existing `CLAUDE.md` blindly. Merge existing project-specific instructions first.
