<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** What a planner has to act on, the urgent first. */
class PlannerList
{
    public function __construct(private readonly Analytics $analytics) {}

    /**
     * Material shortages needed on or before the warning date.
     *
     * @return array<int, object{order_id: int, order_number: string, material_id: int, material: string, unit: string, short: string, need_by: string}>
     */
    public function shortages(string $today): array
    {
        $until = now()->parse($today)->addDays((int) config('production.shortage_warning_days'))->format('Y-m-d');

        return DB::select(<<<'SQL'
            select o.id as order_id, o.number as order_number, m.id as material_id, m.code as material, u.code as unit,
                   (p.required_quantity - coalesce(r.total, 0))::numeric(18,4) as short, op.material_need_by as need_by
            from plan_materials p
            join order_plans op on op.id = p.order_plan_id
            join orders o on o.id = op.order_id
            join materials m on m.id = p.material_id
            join units u on u.id = m.unit_id
            left join (select order_id, material_id, sum(quantity) as total from material_readiness group by order_id, material_id) r
                on r.order_id = o.id and r.material_id = p.material_id
            where o.status in ('planned', 'in_production') and p.required_quantity > coalesce(r.total, 0) and op.material_need_by <= ?
            order by op.material_need_by, o.number, m.code
            SQL, [$until]);
    }

    /** @return list<array{kind: string, label: string, urgent: bool, order_id: int, order_number: string, detail: string, date: string}> */
    public function items(string $today): array
    {
        $items = [];
        $add = function (string $kind, string $label, bool $urgent, object $row, string $detail, string $date) use (&$items): void {
            $items[] = ['kind' => $kind, 'label' => $label, 'urgent' => $urgent, 'order_id' => (int) $row->order_id, 'order_number' => (string) $row->order_number, 'detail' => $detail, 'date' => $date];
        };

        foreach (DB::select("select id as order_id, number as order_number, delivery_date from orders where status = 'confirmed'") as $row) {
            $add('plan', 'Order to plan', false, $row, 'Confirmed and not yet planned.', $row->delivery_date);
        }

        foreach (DB::select("select id as order_id, number as order_number, delivery_date from orders where status in ('confirmed', 'planned', 'in_production', 'packed') and delivery_date < ?", [$today]) as $row) {
            $add('late', 'Delivery date passed', true, $row, 'Not all of it has left.', $row->delivery_date);
        }

        foreach ($this->shortages($today) as $row) {
            $add('shortage', 'Material short', $row->need_by < $today, $row, "{$row->material}: {$row->short} {$row->unit} still to come.", $row->need_by);
        }

        // Sewing stages are what keeps lines busy, so they are the ones to load.
        foreach (DB::select(<<<'SQL'
            select o.id as order_id, o.number as order_number, o.delivery_date, s.label,
                   coalesce((select sum(quantity) from order_lines where order_id = o.id), 0)
                 - coalesce((select sum(quantity) from line_allocations where order_id = o.id and stage_key = s.key), 0) as unloaded
            from orders o
            join order_stages s on s.order_id = o.id and s.enabled and not s.outsourced and s.type = 'sewing'
            where o.status in ('planned', 'in_production')
            SQL) as $row) {
            if ($row->unloaded > 0) {
                $add('loading', 'Not loaded on a line', false, $row, "{$row->label}: {$row->unloaded} pieces.", $row->delivery_date);
            }
        }

        foreach (DB::select(<<<'SQL'
            select o.id as order_id, o.number as order_number, o.delivery_date, l.code, max(a.end_date) as ends
            from line_allocations a
            join orders o on o.id = a.order_id
            join lines l on l.id = a.line_id
            where o.status in ('planned', 'in_production') and a.end_date > o.delivery_date
            group by o.id, l.code
            SQL) as $row) {
            $add('overrun', 'Loading ends after delivery', true, $row, "Line {$row->code} finishes {$row->ends}.", $row->delivery_date);
        }

        foreach (DB::select(<<<'SQL'
            select o.id as order_id, o.number as order_number, j.vendor, j.due_date, j.quantity - j.received - j.rejected as outstanding
            from outsourced_jobs j join orders o on o.id = j.order_id
            where j.status in ('sent', 'partly_received') and j.due_date < ?
            SQL, [$today]) as $row) {
            $add('outsourced', 'Outsourced work overdue', true, $row, "{$row->vendor}: {$row->outstanding} pieces.", $row->due_date);
        }

        foreach (DB::select("select o.id as order_id, o.number as order_number, i.inspection_date from inspections i join orders o on o.id = i.order_id where i.status = 'failed' and o.status in ('in_production', 'packed')") as $row) {
            $add('inspection', 'Final inspection failed', true, $row, 'The lot has to be inspected again.', $row->inspection_date);
        }

        foreach ($this->analytics->bottlenecks() as $row) {
            $add('bottleneck', 'Work piling up', false, (object) $row, "{$row['stage']} holds {$row['holding']} of {$row['ordered']} pieces.", $today);
        }

        usort($items, fn (array $a, array $b) => [$b['urgent'], $a['date'], $a['order_number']] <=> [$a['urgent'], $b['date'], $b['order_number']]);

        return $items;
    }
}
