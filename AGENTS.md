# AGENTS.md — Repository Working Guidelines

## Stack & Layout
- `backend/`: Laravel 13 API (`auth:sanctum`), PHP 8.5, PHPUnit tests (SQLite `:memory:` via `backend/phpunit.xml`), PostgreSQL 18 in Compose.
- `frontend/`: Vue 3 (Vite) SPA served behind Nginx reverse proxy (`/api` -> `utskepl_backend:8000`).
- `docker-compose.yml`: Multi-container stack (`utskepl_postgres`, `utskepl_backend`, `utskepl_frontend`, monitoring services).

## Workflow Rules (P11b)
1. **Spec-First**: Read `PRD.md`, `erd.md`, `openapi.yaml`, and `plan.md` before modifying application code.
2. **TDD Discipline**: Never weaken or edit failing acceptance tests in `backend/tests/Feature/Api/StockMovementTest.php` to make them pass; fix the implementation instead.
3. **Commit Granularity**: Follow `plan.md` step-by-step (1 step = 1 commit). Do not batch unrelated steps.

## Engineering Conventions
- **Database Integrity**: Enforce foreign keys, `UNIQUE`, `NOT NULL`/`NULLABLE`, and value constraints at the migration level.
- **Concurrency & Normalization**: Wrap balance-mutating operations in `DB::transaction()` with pessimistic locking (`lockForUpdate()`). Do **not** store denormalized daily counters on `items`; compute daily outbound counts dynamically from `stock_movements` in UTC.
- **Observability**: Use `App\Services\AuditLogger` (`who`, `what`, `why`) and never log secrets or PII.

## Verification Commands
- Backend test suite (laptop): `cd backend && composer test`
- Frontend production build: `cd frontend && npm run build`
- Container stack: `podman-compose up -d --build` (or `docker compose up -d --build`)
