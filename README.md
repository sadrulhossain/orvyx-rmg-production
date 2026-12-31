# RMG Production

Garment factory production, from the order plan to packing and delivery. A Laravel API and a React admin app; PostgreSQL for data; cache, queue and sessions are in Redis. English only, one factory per installation. Scope: [docs/OVERVIEW.md](docs/OVERVIEW.md); progress: [docs/PHASES.md](docs/PHASES.md).

## Quick start (development)

You need Docker with Compose and a browser.

```sh
git clone https://github.com/sadrulhossain/orvyx-rmg-production.git && cd orvyx-rmg-production
cp .env.example .env          # set APP_KEY=base64:<openssl rand -base64 32> and change every change-me
cp api/.env.example api/.env  # set SUPERADMIN_EMAIL and SUPERADMIN_PASSWORD
docker compose up -d --build   # the node service installs its packages on first start
docker compose exec -T php composer install
docker compose restart php php-queue php-scheduler && docker compose up -d --wait
sh scripts/ensure-test-db.sh
docker compose exec -T php php artisan migrate --seed
```

| URL | What |
|-----|------|
| http://admin.orvyx-rmg-production.localhost:38080 | The application |
| http://api.orvyx-rmg-production.localhost:38080/docs/api | API reference (dev only) |
| http://localhost:38026 | Mailpit, catches outgoing mail |

## Checks

`sh scripts/check.sh` is the final check of a phase. Admin tests: `docker compose exec -T node sh -c 'cd /app && pnpm typecheck && cd web/admin && pnpm test'`. Browser test: `docker compose --profile e2e run --rm --no-deps -T e2e npx playwright test` (set `E2E_EMAIL`, `E2E_PASSWORD`).

## Documentation

[User guide](docs/USER_GUIDE.md), [deploy](docs/DEPLOY.md), [upgrade](docs/UPGRADE.md), [customize](docs/CUSTOMIZE.md), [environment](docs/ENV.md), [patterns](docs/PATTERNS.md), [decisions](docs/DECISIONS.md), [security](docs/SECURITY.md), [versions](docs/VERSIONS.md).
