# Customize

Roles, users, menus (names, order, visibility), settings, logo and favicon are managed in the app. The items below are code changes, followed by `sh scripts/check.sh`.

| Change | Where |
|--------|-------|
| Colours, radii, fonts | `packages/tokens/admin.css` (`@theme`; light and dark variables in `:root` and `.dark`). Use token utilities only, never raw hex |
| Sidebar background | `web/admin/public/images/sidebar-bg-img.jpg` |
| Menu icons | `web/admin/src/components/Icon.tsx` |
| Default process templates, defect codes, certifications | `api/config/process_templates.php`, `defect_codes.php`, `certifications.php` |
| Status flows, batch size | `api/config/statuses.php`, `production.php` |
| A new setting | `api/config/settings.php` |
| A new module | `php artisan make:module <Name>`, then [PATTERNS.md](PATTERNS.md) |
