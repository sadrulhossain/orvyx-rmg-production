# Versions

Checked 2026-11-11. Pin = what we build against. Floor = minimum safe version (never go below).
Dependencies not listed here must not be added (CLAUDE.md rule 2).

| Component | Pin | Floor | Source | Date | Docker Hub |
|-----------|-----|-------|--------|------|------------|
| PHP | 8.5.12 | 8.5.12 | https://www.php.net/releases/8.5/en.php | 2026-11-11 | `php:8.5.12-{cli,fpm}-alpine` exists |
| Laravel | 13.46.0 (`^13.29`) | >=13.46.0 | https://github.com/laravel/framework/releases/tag/v13.46.0 | 2026-12-08 | n/a (composer) |
| Node.js 24 LTS "Krypton" | 24.22.3 | 24.22.3 | https://nodejs.org/en/blog/vulnerability/november-2026-security-releases | 2026-11-11 | `node:24.22.3-alpine` exists (pulled 2026-11-12) |
| nginx | 1.30.7 | 1.30.7 | https://nginx.org/en/CHANGES-1.30 | 2026-12-08 | `nginx:1.30.7-alpine` exists |
| PostgreSQL | 18.6 | 18.6 | https://hub.docker.com/_/postgres/tags?name=18.6-alpine | 2026-11-22 | `postgres:18.6-alpine` exists (18.7 also exists; bump deliberately) |
| Redis | 8.12.2 | 8.12.2 | https://hub.docker.com/_/redis/tags?name=8.12.2-alpine | 2026-12-31 | `redis:8.12.2-alpine` exists |
| phpredis (PECL extension in the php images) | 6.4.0 | 6.4.0 | https://pecl.php.net/package/redis/6.4.0 | 2026-12-31 | n/a (pecl) |
| Mailpit | v1.33.1 | v1.33.1 | https://github.com/axllent/mailpit/releases/tag/v1.33.1 | 2026-11-12 | `axllent/mailpit:v1.33.1` exists |
| Vite | 8.3.8 | 8.3.8 | https://www.npmjs.com/package/vite/v/8.3.8 | 2026-11-12 | n/a (npm) |
| React / React DOM | 19.3.1 | 19.3.1 | https://www.npmjs.com/package/react/v/19.3.1 | 2026-11-12 | n/a (npm) |
| Composer | 2.11.2 | 2.11.2 | https://hub.docker.com/_/composer (tag 2.11.2) | 2026-11-12 | `composer:2.11.2` exists |
| pestphp/pest | 4.7.8 | 4.7.8 | https://packagist.org/packages/pestphp/pest#v4.7.8 | 2026-11-12 | n/a (composer) |
| pestphp/pest-plugin-laravel | 4.1.0 | 4.1.0 | https://packagist.org/packages/pestphp/pest-plugin-laravel#v4.1.0 | 2026-11-12 | n/a (composer) |
| laravel/pint | 1.32.3 | 1.32.3 | https://packagist.org/packages/laravel/pint#v1.32.3 | 2026-11-12 | n/a (composer) |
| larastan/larastan | 3.15.0 | 3.15.0 | https://packagist.org/packages/larastan/larastan#v3.15.0 | 2026-11-12 | n/a (composer) |
| dedoc/scramble | 0.13.53 | 0.13.53 | https://packagist.org/packages/dedoc/scramble#v0.13.53 | 2026-11-12 | n/a (composer) |
| laravel/passport | 13.11.0 | 13.11.0 | https://packagist.org/packages/laravel/passport#v13.11.0 | 2026-11-12 | n/a (composer) |
| spatie/laravel-permission | 8.5.0 | 8.5.0 | https://packagist.org/packages/spatie/laravel-permission#8.5.0 | 2026-11-12 | n/a (composer) |
| phpseclib/phpseclib | 4.0.5 | 4.0.5 | https://packagist.org/packages/phpseclib/phpseclib#4.0.5 | 2026-12-31 | n/a (composer, via Passport) |
| pnpm | 12.18.0 | 12.18.0 | https://www.npmjs.com/package/pnpm/v/12.18.0 | 2026-11-12 | n/a (corepack, `packageManager` in root package.json) |
| tailwindcss | 4.3.5 | 4.3.5 | https://www.npmjs.com/package/tailwindcss/v/4.3.5 | 2026-11-12 | n/a (npm) |
| @tailwindcss/vite | 4.3.5 | 4.3.5 | https://www.npmjs.com/package/@tailwindcss/vite/v/4.3.5 | 2026-11-12 | n/a (npm) |
| postcss | 8.5.32 | 8.5.32 | https://www.npmjs.com/package/postcss/v/8.5.32 | 2026-11-12 | n/a (npm) |
| typescript | 5.9.3 | 5.9.3 | https://www.npmjs.com/package/typescript/v/5.9.3 | 2026-11-12 | n/a (npm; see notes) |
| openapi-typescript | 7.13.0 | 7.13.0 | https://www.npmjs.com/package/openapi-typescript/v/7.13.0 | 2026-11-12 | n/a (npm) |
| @vitejs/plugin-react | 6.3.0 | 6.3.0 | https://www.npmjs.com/package/@vitejs/plugin-react/v/6.3.0 | 2026-11-12 | n/a (npm) |
| @types/react / @types/react-dom | 19.3.0 | 19.3.0 | https://www.npmjs.com/package/@types/react/v/19.3.0 | 2026-11-12 | n/a (npm) |
| @types/node | 24.19.2 | 24.19.2 | https://www.npmjs.com/package/@types/node/v/24.19.2 | 2026-11-12 | n/a (npm; 24.x line to match Node 24) |

## Tools run on demand (not dependencies)
- Trivy: `aquasec/trivy` via `docker run` for image scans (docs/SECURITY.md).

## Notes
- JS dependencies are pinned exactly in each package.json or in the `catalog:` of pnpm-workspace.yaml. TypeScript stays on 5.9.3: openapi-typescript 7.13.0 needs 5.x.
- Admin pins: qrcode-generator 2.0.4 (MIT, no dependencies; bundle ticket QR codes, approved 2026-12-07), react-router 7.18.5, @tanstack/react-query 5.107.1, zustand 5.1.0, vitest 5.1.0, jsdom 31.0.0, @testing-library/react 16.3.3, @testing-library/dom 10.4.2, @playwright/test 1.65.0 (image `mcr.microsoft.com/playwright:v1.65.0-noble`).
- 2026-12-07: laravel/framework 13.45.0 and Symfony 8.2.0 for the advisories of 2026-11-25; `composer audit` and `pnpm audit` clean.
- 2026-12-14: laravel/framework 13.46.0, lcobucci/jwt 5.7.0 and phpseclib 4.0.4 for the open advisories; `composer audit` clean.
- 2026-12-16: Symfony 8.2.2 for the advisories published that day; `composer audit` clean.
- 2026-12-31: phpseclib 4.0.5, guzzle 8.9.1, email-validator 4.0.7, commonmark 2.13.2, carbon 3.17.0 and nette/utils 4.1.7 for the open advisories; `composer audit` clean.
- Floors equal pins and are enforced by `node scripts/check-floors.mjs`.
