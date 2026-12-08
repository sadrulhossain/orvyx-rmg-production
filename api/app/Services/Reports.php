<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/** Tables for a period, the same on screen and in the CSV file. */
class Reports
{
    public const NAMES = ['production', 'quality', 'fabric'];

    public function __construct(private readonly Cutting $cutting) {}

    /** @return array{columns: list<string>, rows: list<list<string|int|float|null>>} */
    public function build(string $name, string $from, string $to): array
    {
        return match ($name) {
            'production' => $this->production($from, $to),
            'quality' => $this->quality($from, $to),
            default => $this->fabric($from, $to),
        };
    }

    /** @return array{columns: list<string>, rows: list<list<string|int|float|null>>} */
    private function production(string $from, string $to): array
    {
        $rows = DB::select(<<<'SQL'
            select t.work_date, l.code as line, o.number, coalesce(s.label, t.stage_key) as stage,
                   sum(t.quantity_in)::int as received, sum(t.quantity_out)::int as passed,
                   sum(t.quantity_rejected)::int as rejected, sum(t.quantity_reworked)::int as reworked
            from line_hour_outputs t
            join lines l on l.id = t.line_id
            join orders o on o.id = t.order_id
            left join order_stages s on s.order_id = t.order_id and s.key = t.stage_key
            where t.work_date between ? and ?
            group by t.work_date, l.code, o.number, s.label, s.sort, t.stage_key
            having sum(t.quantity_in + t.quantity_out + t.quantity_rejected + t.quantity_reworked) > 0
            order by t.work_date, l.code, o.number, s.sort
            SQL, [$from, $to]);

        return [
            'columns' => ['Date', 'Line', 'Order', 'Stage', 'Received', 'Passed', 'Rejected', 'Reworked'],
            'rows' => array_values(array_map(fn (object $r) => array_values((array) $r), $rows)),
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string|int|float|null>>} */
    private function quality(string $from, string $to): array
    {
        $labels = (array) config('production.defect_actions');
        $rows = DB::select(<<<'SQL'
            select o.number, coalesce(l.code, '') as line, coalesce(s.label, d.stage_key) as stage,
                   coalesce(c.name, d.defect_code) as defect, d.action, sum(d.quantity)::int as pieces
            from defect_entries d
            join orders o on o.id = d.order_id
            left join lines l on l.id = d.line_id
            left join order_stages s on s.order_id = d.order_id and s.key = d.stage_key
            left join defect_codes c on c.code = d.defect_code
            where d.work_date between ? and ?
            group by o.number, l.code, s.label, d.stage_key, c.name, d.defect_code, d.action
            order by pieces desc, o.number, defect
            SQL, [$from, $to]);

        return [
            'columns' => ['Order', 'Line', 'Stage', 'Defect', 'What was done', 'Pieces'],
            'rows' => array_values(array_map(fn (object $r) => array_values([...(array) $r, 'action' => $labels[$r->action] ?? $r->action]), $rows)),
        ];
    }

    /**
     * Orders with a lay in the period; the quantities are for the whole order.
     *
     * @return array{columns: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function fabric(string $from, string $to): array
    {
        $orders = Order::query()->whereHas('lays', fn ($q) => $q->where('status', 'cut')->whereBetween('lay_date', [$from, $to]))->orderBy('number')->get();
        $rows = [];

        foreach ($orders as $order) {
            foreach ($this->cutting->fabric($order) as $fabric) {
                /** @var object{code: string, unit_code: string, allowed: string, used: string, balance: string} $fabric */
                $rows[] = [
                    (string) $order->getAttribute('number'), $fabric->code, $fabric->unit_code, $fabric->allowed, $fabric->used,
                    $fabric->balance, Analytics::percent((float) $fabric->allowed, (float) $fabric->used),
                ];
            }
        }

        return ['columns' => ['Order', 'Fabric', 'Unit', 'Allowed', 'Used', 'Balance', 'Allowed as % of used'], 'rows' => $rows];
    }
}
