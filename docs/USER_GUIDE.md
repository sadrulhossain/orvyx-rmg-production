# User guide

What to do, in the order a factory does it. A screen shows only what your role allows.

## Set up once
1. **Settings**: factory name, logo, time zone; switch on alert emails if you want them.
2. **Users and roles**: one account per person; give floor roles their lines under line staff.
3. **Master data**: buyers, materials, sizes, colours, units (CSV import is available).
4. **Floor setup**: sections, lines, machines, operations, defect codes and process templates.
5. **Operators**: a number and PIN for each worker who enters at a shared computer, and tick the accounts that are station computers.

## For each order

**Before cutting:** record the buyer approval on the order. Each lay names its cutting table; cutting it makes one bundle per piece position on the marker, with pieces numbered by ply.

**Pricing an order:** under Orders > Quotations add a quotation (style, quantity, production days, dollar rate). Price the goods, enter the cost heads and the profit, choose the colours and the size ratio, and save the cost sheet. Print it for the buyer. "Confirm as order" creates the order with the price and production days fixed.
1. Create the **style** with its bill of materials and operation breakdown.
2. Create the **order** with colour and size quantities and packing rules, then confirm it.
3. Make the **order plan**; record material as it arrives; watch the shortage list.
4. Load the order on **lines**; the hourly target comes from the standard time.
5. **Cutting**: enter the lay and its rolls, cut it, print the bundle tickets.
6. **Floor**: record pieces received and passed by line and hour; send and receive outsourced work.
7. **Quality**: record defects, finish rework, make the final inspection.
8. **Packing**: pack cartons, make the packing list, then the delivery note.

## Every day

**After sewing:** on "Finishing stations" each station types the pieces in and out per order and day; each check point types the pieces checked and the defective ones by the process at fault, then how they ended.

**Suggestions:** once orders are finished, the line setup and the quotation show the normal output, lines and machines learned from them beside your figures. Type your own values under "Planner values". Mark a finished order abnormal to leave it out.
- **Planner list**: what needs action, urgent first.
- **Live dashboard** and **wall board**: lines against target. Figures are only as fresh as the entries; check "last entry".
- **Reports**: production, quality and fabric utilisation for up to 92 days, with CSV export.

## At a station computer
Type your operator number and PIN in the bar at the top, enter your work, then press **Done**. The bar empties by itself after two minutes without use. Five wrong PINs lock an operator for 15 minutes; a new PIN unlocks.

## Demo data
On a system without orders: `php artisan db:seed --class=DemoSeeder`. It adds made-up master data (codes start with `DEMO`), three orders and one operator, whose PIN is printed once. There is no remove command, so use it on a demo installation, not on a live one.
