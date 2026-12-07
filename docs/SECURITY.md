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
| Cached data | Dropped when the session ends | `web/admin/src/queryClient.ts` |

## Open
- Container images have not been scanned for this application (`docker run aquasec/trivy image <image>`); do it in RP7.
- Sign-in and sign-out are not written to the audit log.
- Station PINs (RP7): hashed, attempt-limited, audited; they never replace sign-in.
