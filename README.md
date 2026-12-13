# Universal Store Platform

Theme-based e-commerce platform: one codebase, one store per deployment, with themes for Baby, Electronics, Clothing, Books, Gadgets and Organic Food. First store: **BUBELLE** (baby, mother and kids, Bangladesh) on the Baby theme.

Stack: Next.js + TypeScript storefront, Laravel API, Filament admin, MySQL, Redis.

## Planning docs (Phase 0)

- [Project audit](docs/PROJECT_AUDIT.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Theme system and Appearance admin](docs/THEME_SYSTEM.md)
- [Entity relationship design](docs/ERD.md)
- [API contract](docs/API_CONTRACT.md)
- [Implementation roadmap and open decisions](docs/IMPLEMENTATION_ROADMAP.md)

## Repository layout

| Path | What |
|---|---|
| `backend/` | Laravel 13 API (`/api/v1`) + Filament 5 admin (`/admin`) |
| `frontend/` | Next.js 16 storefront (TypeScript strict, Tailwind 4) |
| `docs/` | Architecture, ERD, API contract, theme system, roadmap |
| `docker-compose.yml` | Local MySQL 8.4, Redis 7 and Mailpit |
| `.github/workflows/ci.yml` | CI: Pint + PHPUnit on MySQL; ESLint, type check, Vitest, build |

## Local setup

Requirements: PHP 8.3+ with `pdo_mysql`, Composer 2, Node 22+, Docker.

```bash
# 1. Services (MySQL, Redis, Mailpit)
docker compose up -d

# 2. Backend
cd backend
cp .env.example .env          # set DB_PASSWORD=store_local_password
composer install
php artisan key:generate
php artisan migrate
php artisan make:filament-user   # first admin login
php artisan serve                # http://localhost:8000  (admin: /admin)

# 3. Frontend (new terminal)
cd frontend
cp .env.example .env.local
npm install
npm run dev                      # http://localhost:3000
```

Health check: `GET http://localhost:8000/api/v1/health`. Mail preview: http://localhost:8025.

## Checks (same as CI)

```bash
cd backend  && vendor/bin/pint --test && php artisan test
cd frontend && npm run lint && npm run typecheck && npm test && npm run build
```
