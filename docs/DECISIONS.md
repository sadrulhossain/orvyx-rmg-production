# Decisions

Log of architecture decisions. Format: `## NNN - Title` / Date / Decision.

## 001 - API only, JSON errors
Laravel serves routes under `/api/v1` (plus the sign-in pages). Every exception renders as `{"error": {"code", "message", "details"?}}` via `App\Exceptions\JsonErrorRenderer`; 5xx messages are hidden unless `APP_DEBUG`. Scramble serves the API reference at `/docs/api` (local only).

## 002 - PostgreSQL 18, no Redis
Superseded by 032.

Cache, sessions and queue use the database drivers. Dashboards poll; there are no websockets. Tests run in the php container against `<POSTGRES_DB>_testing`, never the dev database.

## 003 - Sign-in: Authorization Code + PKCE (Passport 13)
The admin is a public first-party client (fixed id `OAUTH_ADMIN_CLIENT_ID`, S256 only, no consent screen, password grant off). The API login page uses a session guard, so a reload signs in again silently. Access token 1 h, refresh 30 d. Tokens live in memory only. nginx makes the admin same-origin with `/api/*` and `/oauth/token`.

## 004 - Authorization
Spatie roles and permissions on guard `api`; `Gate::before` lets `superadmin` through. A menu group shows only with a visible child.

## 005 - phpseclib 4.0.3 overrides Passport's 4.0.1 pin
Passport 13.11.0 requires exactly 4.0.1, which has advisory PKSA-h7cz-q7zq-mdkt. `api/composer.json` requires `"4.0.3 as 4.0.1"`. Drop the alias when Passport allows 4.0.3 or later.

## 006 - One pnpm workspace, source-only packages
`web/*` and `packages/*` share one lockfile and the `catalog:` versions. `@orvyx/api-types` is generated from `packages/api-types/openapi.json`; export the spec from a migrated database, or field types degrade to `string`.

## 007 - Menus come from the code
2026-12-07. Module seeders create menu rows. The client can rename, reorder and hide them; there are no create or delete routes or permissions.

## 008 - Config catalogs
2026-12-07. `config/process_templates.php`, `config/defect_codes.php`, `config/certifications.php` hold defaults the database will override (RP1, RP3, RP4). `config/statuses.php` and `config/production.php` are fixed rules. The garment stages, defect codes and status flows rest on assumptions: no factory forms were available. Check them with a factory before RP2.

## 009 - Default roles
2026-12-07. Nine roles are seeded from `config/permissions.php` (`grants`); `admin` is the Administrator and is the only protected one. Seeding is additive: re-running it restores a default grant or default role the client removed. To be settled before the first release (RP7).

## 010 - Host ports
2026-12-07. The dev stack uses the 38xxx block.

## 011 - Master data
2026-12-07. Records are matched by a unique `code` (uppercase; lowercase for units and certification keys). Records in use are set inactive rather than deleted. Standard certifications are seeded from config, cannot be deleted and keep their key. Merchandisers edit master data; general managers and planners read it. CSV import and export: buyers, materials, sizes, colours; at most 5,000 rows and 2 MB a file.

## 012 - Orders and the order plan
2026-12-07. An order takes its style's buyer and a copy of the bill of materials. Quantities, materials and certification needs can change while the order is draft or confirmed; after planning, remove the plan first. Saving the plan is what makes an order planned: requirement = consumption x pieces x (1 + wastage), rounded up to 4 places, and batches of the plan's size per colour and size. Material received is typed in per order (there is no store); a wrong entry is deleted, not edited. Closing needs `orders.close`.

## 013 - Attachments
2026-12-07. One `documents` table serves styles and orders. Files live under `private/` on the uploads volume, so the existing volume and backup cover them; nginx answers 404 there and the only way in is the authenticated download. `UPLOADS_MAX_MB` defaults to 20 because tech packs are large; it also raises the image limit on the server.

## 014 - Process templates and line loading
2026-12-07. A client's template replaces the config default for a garment type; a stage can only follow stages listed above it. An order copies the template when it is planned. A line's capacity is operators (no more than its registered machines) plus helpers. Hourly target = floor(workers x 60 x efficiency / standard minutes of the stage), or typed when the style has none. Finishing day counts 8 hours a day and skips Fridays (`config/production.php`; to be confirmed with a factory). The cutting plan is the line loading of the cutting stage.

## 015 - Cutting
2026-12-07. A lay is one fabric and colour; bundles are its plies times the marker ratio, split by the plan's batch size and never mixing shade lots. Shade lots live on bundles, not on planned batches. The first cut puts the order in production. A cut can be reopened until something is recorded against its bundles. Fabric allowed = bill of materials x pieces cut, with wastage; used = rolls plus panel replacements.

## 016 - QR codes
2026-12-07. Bundle tickets use `qrcode-generator` (approved). The code is `<order number>#<bundle number>`, readable by eye and typed if a scanner fails.

## 017 - Floor tracking
2026-12-08. `stage_counts` is the ledger; `line_hour_outputs` holds the hourly totals dashboards will poll. A stage receives no more than the stages before it passed (switched-off stages are looked through) and passes or rejects no more than it received, not counting pieces in rework. Cutting's output is the pieces in bundles and is never typed. A bundle ticket is optional on a count: hourly line counts come first, and some garments have no cutting. A wrong entry is removed, not edited. The first count or defect puts a planned order in production. An outsourced stage is counted only through its jobs: sending is its input, what comes back its output.

## 018 - Quality
2026-12-08. Standard defect codes are seeded from config, cannot be deleted and keep their key. A defective piece is repaired on the spot, sent for rework (to the stage's `rework_to`) or rejected as B or C grade. Part recovery means parts replaced during rework. The operator is a typed number until station PINs (RP7). A final inspection passes when the defective pieces in the sample are within the typed limit; AQL tables are not built in (to be confirmed with a factory).

## 019 - Line staff
2026-12-08. Without `floor_tracking.all_lines` a user sees and records only the lines they are added to under Line staff; line supervisors, quality inspectors and the finishing in-charge are limited this way. Work in progress per order is not line-limited. Cutting screens are not line-limited.

## 020 - Packing and delivery
2026-12-08. Finishing is counted on the floor screen; packing is counted only from cartons, each on a packing line, so no more is packed than the stages before passed. Cartons hold the same contents per entry; a carton that differs from the buyer's rule is allowed and marked. A colour and size cannot be packed above the ordered quantity (`config/orders.php`, `over_packing_percent`). Cartons go on a packing list, and one delivery note takes one list out. A person marks the order packed (short shipments happen); it becomes delivered when every carton has left. Dispatch is refused while a final inspection is pending or failed; an order with none can ship. Buyer returns are recorded against a delivery and change no counts. An order with goods shipped cannot be cancelled.

## 021 - Live figures
2026-12-08. Dashboards poll every 30 seconds. A line's output is what it passed on stages of its section's kind of work. Hours worked are the hours with an entry, so a line is not judged for hours not yet typed; the age of its last entry is shown. Of target = pieces against loaded targets; behind below 80%. Efficiency = pieces x standard minutes / (workers x hours x 60). Defects per 100 = defective pieces / pieces checked (through a quality stage on the line, else its output); each defect entry counts pieces, so right first time = 100 minus that. A bottleneck is the stage of a running order holding at least 20% of it. The thresholds are in `config/production.php` and are assumptions to confirm with a factory. Charts are plain SVG; no chart library.

## 022 - Alerts
2026-12-08. `alerts:send` runs every 15 minutes: lines behind after 2 hours worked (to the line's staff and those who see all lines), and shortages needed within 3 days (to those who record material). Each matter is told once. In-app needs `notifications.view`; email is one digest per run and is off until the `alert_emails` setting is on. The `timezone` setting decides the factory's today.

## 023 - Operator PINs
2026-12-08. Operators are their own records, not users: a number, a name and a hashed PIN. An account marked as a station must send both with every change, and entries and audit lines keep the operator. What a station may do still comes from its role and line staff. Reading needs no PIN. The admin forgets the PIN after two minutes without use. Short PINs resist guessing only through the lock (5 tries, 15 minutes); anyone who knows an operator number can lock that operator.

## 024 - Reports
2026-12-08. Reports are built on request from the records, up to 92 days, the same table on screen and in CSV. Fabric utilisation lists orders with a lay cut in the period and shows whole-order quantities.

## 025 - Batches, requirements and money
2026-12-14. A batch is a pack of 12 pieces of one colour in the order's size ratio (`orders.size_ratio`); `batches.size_id` is empty for new batches. Total batches = quantity / 12 rounded up once; the batches of one colour are not rounded. A bill of materials line has a basis (per piece, per batch, per order), a wastage percent, a rounding rule and a flag `by_colour_set` (counts total batches / number of colours, for cartons). The conversion to a purchase unit (144 buttons = 1 gross) is on the item. A plan keeps for each material the required quantity in its stock unit, the raw quantity, the quantity lost to rounding, the purchase quantity and the inputs of each line. Orders have a currency (USD or BDT) and an exchange rate (value of one unit in BDT). Money values are stored as integers in 1/10000 of the currency (`App\Support\Money`); the code base held no money values before RP10, so nothing was migrated.

## 026 - Line setup by the planner
2026-12-14. The setting `calculated_line_setup` is off by default: the machines-needed calculation from standard minutes, the efficiency percent, the manpower ratios and line balancing (RP8, RP9) do nothing until it is turned on. The planner enters, per order, line and process, machine types (free labels) and quantities and the operators (`order_line_setups`). Machines are counted by type, not by machine: a quantity is refused above the machines of that type in the pool that are free on the dates (less other open orders' setups and RP8 assignments), a line is refused above its capacity (its own `machine_capacity`, else `machines_per_line`) and a line cannot be on two open orders on overlapping dates. Target per hour per line = quantity / (days x production hours x lines), the days counted inclusive from the earliest start to the latest end; shown unrounded and rounded up, and the planner may override it per line. Processes per garment type are config defaults (`config/garment_processes.php`) replaced as a whole by the planner's list in the database; of the full-sleeve shirt, six are marked complicated (cuff, back and front join, collar making, collar band, collar joint, pocket), an assumption until the sheet's asterisks are confirmed. A change to a saved allocation needs a date and a reason and is kept as a move. A template is copied into the order, never linked. The floor model (area, lines, machines per line, footprint) and the production hours per day are settings.

## 027 - Hourly line report
2026-12-14. The line supervisor types the pieces made in each hour on the line report (`hourly_counts`), kept apart from the stage ledger of the floor screen. The work calendar is eight settings (shift, two breaks, overtime). Only regular and overtime hours accept an entry; a break does not. Output counts in the totals whatever the hour; hours spent are the regular hours that have an entry, so overtime hours are never counted and an hour typed as 0 is spent. Expected output is the order quantity split evenly over the order's lines (the rest to the first); target per hour = expected / (days x production hours); required per hour = remaining / remaining regular hours. The line report and the daily report use the floor tracking permissions and the line scope of the floor screen. The efficiency from standard times is gone from the live dashboard and the wall board; they show output against target, the current rate and the required rate. Every count keeps the garment type, the day number, the machines assigned from the RP8 pool and the machines in the planner's line setup, and an order can be marked abnormal once packed. Nothing is calculated from them yet (RP16).

## 028 - Costing and quotation
2026-12-16. A quotation prices one batch: goods (the style's bill of materials per batch at a typed unit price, and lump sums), seven manufacturing cost heads (`config/quotations.php`, typed or taken from the saved default) and profit (an amount, or a percent of goods plus manufacturing). The goods quantities copy basis and wastage from the bill of materials but not its rounding rules, which belong to a whole order, and stay editable. The quoted unit price is batch price / 12 rounded up to the next 0.10 (50.45 gives 4.30 and a batch of 51.60); order value = quantity x quoted unit price. Lines needed = quantity / (days x production hours x normal rate), with the rate typed by hand. Confirming makes a confirmed order with the colour and size breakdown, the style's bill of materials, currency, rate, quoted price and production days; no request changes the price, the days, the currency or the rate afterwards, and the planner's target per hour uses those days. A confirmed quotation cannot be changed. The price on an order is shown only to users who may view quotations. The buyer's printout shows no costs or profit.

## 029 - Cutting: approval, lays and bundles
2026-12-16. An order carries the buyer approval (date, reference, who on the buyer's side); planning, editing or cutting a lay is refused without it, and nothing else is checked beyond the order being planned or in production with a cutting stage. A lay names its cutting table. Cutting makes one bundle for each piece position of a size on the marker, holding that piece from every ply, numbered by ply; this replaces the 12-piece bundles of 015. A bundle never mixes shade lots: with several, each lot gets its own bundles over its run of ply numbers, in the order the rolls were entered. Piece numbers are stored only for defective pieces (defect entries and panel replacements), optionally. The fabric cut of a lay is typed, or marker length x plies; wastage = (used - cut) / used per order and fabric, with replacement fabric counted as used, against the highest wastage percent of that fabric on the order's bill of materials. A cutting table takes at most one cutting user; a table with one accepts entries only from them and from users who work on every line.

## 030 - Finishing stations, checks and packaging
2026-12-16. The stations after sewing are stages of the process template (`config/process_templates.php`, keys named in `config/stations.php`): sewing-line check, thread cutting, check, button attach, check, wash and dry (optional), label attach, check, ironing, check, packaging. Each but packaging is switched off per order on its stages; garments that wash earlier keep their washing stage where it was. They replace pressing and the final check for orders planned from now on; orders already planned keep their own stages. A station keeps one in and out figure per order and day; a check records pieces checked and the defective ones by the process at fault, later resolved as reworked, recovered or scrapped, with faulty parts. Both write to the stage ledger, so good = checked - defective, open pieces are the check point's work in progress and packing takes no more than passed. Packaging is counted from the cartons, as before. A station or check point takes at most one user; one with a user accepts entries only from them and from users who work on every line. The packing method "one batch of each colour" builds a carton from the order's size ratio; weight and size are optional. The earlier quality and final inspection screens stay.

## 031 - Learning and suggestions
2026-12-16. Values are learned on request per garment type from the hourly counts and line setups of packed, delivered or closed orders not marked abnormal; nothing is stored or sent outside. A line is past its ramp-up from the first day whose hourly rate (regular hours) reaches 90% of its best day (`config/learning.php`). Normal output is the average over orders of the rate after ramp-up; machine-minutes per piece of a process (machines x 60 / rate) is the lowest over the orders, using the line setup as it now stands. Ramp day d is the d-th day with entries, as a percent of the line's share / setup days, averaged over orders; lines needed with ramp counts each day as that percent against the line's own steady level, at most 1. The planner can type a rate, machine-minutes, standard minutes or a ramp percent over them (`planner_values`). Suggestions show on the planner's line setup and the quotation beside the chosen values and change nothing. With standard minutes entered, each process shows pieces x SMV / (its operators x regular minutes entered) and the observed SMV / machine-minutes.

## 032 - Cache, sessions and queue on Redis
2026-12-31, at the client's request. One Redis service with the phpredis extension, no published port, a password in production, the append-only file on its own volume. Failed jobs and job batches stay in PostgreSQL. Jobs are queued after the database commit. Redis is not backed up: nothing in it is a record, and restoring old queued jobs could send mail twice. `restore.sh` flushes it.
