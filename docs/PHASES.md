# Phases

Tick a phase only when it is finished and committed. Each phase has its own branch, merged manually into `main` before the next one starts (see CLAUDE.md).

| Done | # | Phase | Branch |
|------|---|-------|--------|
| [x] | RP0 | Setup, trim, config catalogs, default roles | `feature/phase-rp0-setup-trim-catalogs` |
| [x] | RP1 | Master data (buyers, materials and categories, sizes, colours, units, certifications) and CSV import | `feature/phase-rp1-master-data` |
| [x] | RP2 | Orders, styles, bills of materials, tech pack files, order plan, material readiness | `feature/phase-rp2-orders-order-plan` |
| [x] | RP3 | Process templates, sections, lines, planning and line loading, cutting | `feature/phase-rp3-planning-cutting` |
| [x] | RP4 | Floor tracking and quality | `feature/phase-rp4-floor-tracking-quality` |
| [x] | RP5 | Finishing, packing, delivery | `feature/phase-rp5-finishing-packing-delivery` |
| [x] | RP6 | Live analytics, wall board, planner list | `feature/phase-rp6-live-analytics` |
| [x] | RP7 | Reports, bundle tickets, station PINs, hardening, demo data, docs | `feature/phase-rp7-reports-release` |
| [x] | RP8 | Layout and line setup per order: buildings, floors, machine pool, machines and operators per operation, templates | `feature/phase-rp8-layout-line-setup` |
| [x] | RP9 | Line balancing | `feature/phase-rp9-line-balancing` |
| [x] | RP10 | Order, bill of materials and requirement corrections; currency | `feature/phase-rp10-order-bom-corrections` |
| [x] | RP11 | Line setup by the planner (change on top of RP8) | `feature/phase-rp11-line-setup-by-planner` |
| [x] | RP12 | Hourly line report and required rate | `feature/phase-rp12-hourly-report` |
| [x] | RP13 | Costing and quotation | `feature/phase-rp13-costing-quotation` |
| [x] | RP14 | Cutting | `feature/phase-rp14-cutting` |
| [x] | RP15 | Finishing, QC and packing | `feature/phase-rp15-finishing-qc-packing` |
| [x] | RP16 | Learning and suggestions (after the first real orders) | `feature/phase-rp16-learning-suggestions` |
| [x] | RP17 | Security fix: update the PHP packages with open advisories so `composer audit` passes | `feature/phase-rp17-security-bump` |
| [x] | RP18 | Cache, sessions and queue on Redis | `feature/phase-rp18-redis` |

## Foundation additions

Not in the code base yet. Each is built inside the phase that first needs it (decided 2026-12-07 for filters and CSV in RP1).

| Addition | First needed |
|----------|--------------|
| ~~Server-side sorting, filters and search in tables~~ done | RP1 |
| ~~CSV import and export~~ done | RP1 |
| ~~Document attachments~~ done | RP2 |
| ~~Printing: bundle tickets with QR codes, packing lists, delivery notes~~ done | RP3 |
| ~~In-app and email notifications~~ done | RP6 |
| ~~Charts~~ done | RP6 |

## Out of scope

Store stock and purchasing, payments, CRM, bonded warehouse and customs reports, accounting, payroll and piece-rate wages.
