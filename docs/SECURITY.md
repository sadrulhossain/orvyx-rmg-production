# Security

Gates (part of `sh scripts/check.sh`): `composer audit`, `php artisan security:routes`, `sh scripts/check-secrets.sh`, `node scripts/check-floors.mjs`. Also run `pnpm audit`.

## Controls in place

| Area | Control | Where |
|------|---------|-------|
| Sign-in | Authorization Code + PKCE, S256 only; tokens in memory; logout revokes both | `RequirePkceS256`, `AuthHardeningTest`, `OauthPkceTest` |
| Access | Every signed-in route has a permission or policy | `AuditRoutes`, `RouteAuditTest` |
| Escalation | A user can grant only permissions and roles they hold; superadmin never assignable; last active superadmin protected | `GrantablePermissions`, `AssignableRoles`, `UserPolicy` |
| Rate limits | Per account, per address and per sign-in; client address trusted only from `TRUSTED_PROXY_CIDR` | `AppServiceProvider`, `ThrottleTest` |
| Audit log | Append-only in the model and by a database trigger; secrets redacted | `AuditLog`, `AuditLogTest` |
| Secret settings | Encrypted, write-only, never public | `Settings`, `SettingsTest` |
| Uploads | Validated by content, random names, served as static files | `MediaService`, `AuthHardeningTest` |
| Attachments | Under `private/`, never served by nginx; download needs the record's view permission; type checked by name and content | `DocumentStore`, `DocumentTest` |
| Headers and CORS | Security headers and CSP per vhost; cross-origin closed by default | `docker/nginx/`, `config/cors.php` |
| Operator PINs | Station accounts need a PIN for every change; PINs hashed, 5 tries then a 15 minute lock, failures audited; never a substitute for sign-in | `RequireOperatorPin`, `StationReportTest` |
| Sign-in log | Sign-in, sign-out and failed sign-in are in the audit log | `LoginController`, `StationReportTest` |
| Cached data | Dropped when the session ends | `web/admin/src/queryClient.ts` |
| Line setup | Every line-plan, balancing and skill route needs `line_plans.*`; a machine or operator cannot be double-booked, enforced under row locks | `LinePlanController`, `LineSetup`, `LineSetupTest`, `LineBalancingTest` |

Last run 2026-12-14 (end of RP9): `composer audit` and `pnpm audit` clean after laravel/framework 13.46.0, lcobucci/jwt 5.7.0 and phpseclib 4.0.4; `security:routes`, secrets and floors checks pass. The new routes add no upload, secret or public endpoint.

## Image scan
2026-12-14, Trivy 0.76.2, HIGH and CRITICAL: the production PHP and nginx 1.30.7 images, built from main after RP9, are clean (their Dockerfiles apply Alpine updates). Scan a saved image so the scanner needs no access to Docker:

```sh
docker save -o image.tar <image>
docker run --rm -v "$PWD:/scan:ro" aquasec/trivy:0.76.2 image --severity HIGH,CRITICAL --input /scan/image.tar
```

## Open
- The stock `postgres:18.6-alpine` image (scan of 2026-12-14) has 33 HIGH findings in Alpine libraries, and 25 HIGH and 1 CRITICAL in the Go runtime of its `gosu` helper. It is not published outside the compose network. Move to a newer tag once one scans better.
