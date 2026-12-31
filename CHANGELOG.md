# Changelog

## Unreleased
- Security: updated phpseclib, guzzle, email-validator, commonmark, carbon and nette/utils for open advisories.
- Cache, sessions and queue moved to Redis. Before upgrading, add `REDIS_VERSION`, `PHPREDIS_VERSION` and `REDIS_PASSWORD` to `.env.prod`; see docs/UPGRADE.md.
- RP7: production, quality and fabric utilisation reports with CSV; operator PINs for shared station computers; sign-in, sign-out and failed sign-in in the audit log; demo data; user guide. Production images apply Alpine updates; nginx 1.30.7 (set `NGINX_VERSION` in your env file).
- RP6: live section and line dashboard with an hourly chart, wall board, planner list, and in-app and email alerts. New settings: factory time zone and alert emails.
- RP5: cartons by the packing rule, packing lists, delivery notes (both printable), buyer returns; orders move to packed and delivered from these screens.
- RP4: stage counts with hourly line output and work in progress; outsourced send and receive; defect codes, defect entry, rework with parts replaced, reject grades and final inspections; line staff, which limits floor roles to their own lines.
- RP3: process templates with a per-order copy; sections, lines, machines and operations (with CSV); operation breakdowns; line loading with hourly targets; cutting with lays, bundles, QR tickets, panel replacement and fabric used against allowed.
- RP2: styles with bills of materials; orders with colour and size quantities, certification needs, packing rules and a status flow; order plan with requirements and batches; material received and the shortage list; private file attachments. The upload limit default is now 20 MB.
- RP1: master data (buyers, materials and categories, sizes, colours, units and conversions, certifications); search, filters and sorting in lists; CSV import and export. The type scale is one step smaller. Re-seeding no longer overwrites menu edits.
- RP0: application setup with users, roles, menus, settings, audit log and sign-in; nine default factory roles; config catalogs for process templates, defect codes, certifications, status flows and production rules. Menus can be renamed, reordered and hidden, not created or deleted.
