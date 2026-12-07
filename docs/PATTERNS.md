# Reference patterns

Copy these shapes, do not invent new ones. Reference module: Users (`User*` under `api/app`);
singleton reference: Settings. Paths below are relative to `api/app` unless noted.

## New module
`php artisan make:module Product` writes the model (with `Auditable`), migration, policy, requests, resource, controller, menu seeder and a test file, and registers permissions, routes and the seeder at the `// <make:module ...>` markers. Then run `pint`, `migrate`, `permissions:sync` and the new tests, and add the default `grants` for the roles that need them.

1. **Migration + Model**: `#[Fillable]`, `casts()`. Quantities are `decimal` columns, never floats.
2. **Policy**: one method per action, `$user->checkPermissionTo('<module>.<action>')`.
3. **FormRequest**: `authorize()` returns `$this->user()?->can(...)` (403 comes before validation); `rules()` use `sometimes` for PATCH.
4. **Resource**: explicit field list, no model dumps.
5. **Controller**: thin. Reads call `Gate::authorize()`; writes type-hint the FormRequest. The first docblock line is the Scramble title. Never build error JSON by hand.
6. **Routes** in `routes/api.php`, inside the `auth:api` group. No create/delete for seeded rows. Non-model routes use `->middleware('can:<perm>')`.
7. **Seeder** extends `ModuleSeeder` (menu tree; re-seeding keeps the client's names, order and visibility). Seed starting records only into an empty table, or with `firstOrCreate` for config keys. One seeder may serve a group of modules (`MasterDataModuleSeeder`).
8. **Tests**: 401 anonymous, 403 missing permission, happy path, 422 validation (assert the field keys), seeder idempotence. Authenticate with `actingAsRole($role, [$perms])`.

## Lists and CSV
- List endpoints go through `Support/ListQuery::get()`: `search`, `sort` (`-` reverses), typed filters, `all=1` for dropdowns. Only listed columns can be sorted or filtered.
- CSV: a `Csv/<Model>Csv` sheet (columns, export, attributes, rules) plus `use HandlesCsv` on the controller and the `export` / `import` routes before the resource route. Rows match on `code`; the rules are the form request's static `fields()`; one bad row rolls the file back.
- Admin: `search`, `filters`, `csv` on the module config and `sortKey` on columns.

## Permissions, settings, audit
- Permissions exist only in `config/permissions.php` (`modules` and default `grants`); `permissions:sync` applies them (`--prune` removes undeclared ones).
- Settings exist only in `config/settings.php`. Read with `App\Support\Settings::get('key')`, write with `Settings::set([...])`. `secret` settings are encrypted, write-only and never public.
- Audit: models use `App\Models\Concerns\Auditable`. Writes that skip model events (bulk updates, pivot syncs) call `App\Support\Audit::record($event, $subject, $old, $new)`. Redacted names are in `config/audit.php`; the table is append-only.

## Uploads
- `Services/MediaService`: `store($file, '<dir>')` returns the path kept in the model; `describe($path)` goes in the Resource; `delete($old)` on replace or remove.
- Images upload through their own multipart endpoint `POST|DELETE <resource>/{id}/image`, validated with `MediaService::imageRules()`.
- Files live at `<dir>/<random>/original.<ext>`; the queued `Jobs/GenerateWebpVariants` adds `<width>.webp`.
- Files that are not public images go through `DocumentStore` (private folder, authenticated download), never a public disk path.

## Lines and detail pages
- A parent's child rows are saved as a whole with `SyncLines::sync($parent->lines(), $rows, $key)`, so only real changes are audited.
- A module with its own record page sets `detail: true` in its CrudConfig; the page reuses `CrudForm` and `useSave`.

## Config and environment
- `env()` is read only in `config/*.php`.
- Tests force their environment in `tests/bootstrap.php`; compose env beats phpunit.xml. Each compose service lists its own `environment:`.

## Admin app
- A CRUD screen is one entry in `web/admin/src/modules.tsx`: `key` (permission prefix), `path` (matches the menu row), `endpoint`, `columns`, `fields`. `rowActions`, `canCreate`, `rowCanEdit` / `rowCanDelete`, a field's `when` and `optionsFrom` cover the variations. `image: true` adds the image panel. `reorder: {endpoint, group?}` adds drag ordering.
- Pages that are not CRUD (settings, audit log) get their own route in `router.tsx`.
- Shared pieces: `DataTable`, `FormField`, `ConfirmDialog`, `Toast`; do not add a second of any.
- Data: type with `components['schemas'][...]` from `@orvyx/api-types`; call through `src/api.ts`, never raw fetch. Use `can('x.y')` for UI gating; the API remains the authority.
- Uploads use `lib/upload.ts` (progress).
- Theme: token utilities only (`bg-primary-600`, `text-ink`, `border-line`). Tailwind only sees literal class names.
- After API changes: `php artisan scramble:export --path=storage/openapi.json`, move it to `packages/api-types/openapi.json`, `pnpm generate:types`, commit both.
- Dev edits may not reach the Vite watcher on Windows: restart the node service.

## Rate limits and security gates
- `AppServiceProvider`: `api` 300 a minute per account, `public` 60 a minute per address, `login` 10 a minute per address and email. A new anonymous route joins the `public` group.
- Every `auth:api` route needs `can:` or a policy/Gate call (`php artisan security:routes`); do not add allowlist entries.
- nginx: include `snippets/security-headers.conf` in every server and in every location that sets its own `add_header`.

## Production
- Production lives in `docker-compose.prod.yml` + `docker/prod/` + `.env.prod`. Publish only 80 and 443.
- A new env variable goes in the compose `environment:`, `.env.prod.example` and ENV.md.
- A new service needs `restart: always`, a healthcheck, the logging anchor and `depends_on` with `condition: service_healthy`.
- A new volume must be added to `scripts/backup.sh` and `restore.sh`.
