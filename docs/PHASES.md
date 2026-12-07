# Phases

Tick a phase only when it is finished and committed. Each phase has its own branch, merged manually into `main` before the next one starts (see CLAUDE.md).

| Done | # | Phase | Branch |
|------|---|-------|--------|
| [x] | RP0 | Setup, trim, config catalogs, default roles | `feature/phase-rp0-setup-trim-catalogs` |
| [ ] | RP1 | Master data (buyers, materials and categories, sizes, colours, units, certifications) and CSV import | `feature/phase-rp1-master-data` |
| [ ] | RP2 | Orders, styles, bills of materials, tech pack files, order plan, material readiness | `feature/phase-rp2-orders-order-plan` |
| [ ] | RP3 | Process templates, sections, lines, planning and line loading, cutting | `feature/phase-rp3-planning-cutting` |
| [ ] | RP4 | Floor tracking and quality | `feature/phase-rp4-floor-tracking-quality` |
| [ ] | RP5 | Finishing, packing, delivery | `feature/phase-rp5-finishing-packing-delivery` |
| [ ] | RP6 | Live analytics, wall board, planner list | `feature/phase-rp6-live-analytics` |
| [ ] | RP7 | Reports, bundle tickets, station PINs, hardening, demo data, docs | `feature/phase-rp7-reports-release` |

## Foundation additions

Not in the code base yet. Each is needed by the phase shown and is either done first on its own or inside that phase.

| Addition | First needed |
|----------|--------------|
| Server-side sorting, filters and search in tables | RP1 |
| CSV import and export | RP1 |
| Document attachments (only images can be uploaded today) | RP2 |
| Printing (packing lists, delivery notes, bundle tickets with QR codes) | RP3 |
| In-app and email notifications | RP6 |
| Charts | RP6 |

## Out of scope

Store stock and purchasing, payments, CRM, bonded warehouse and customs reports, accounting, payroll and piece-rate wages.
