<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/** Tables for a period, the same on screen and in the CSV file. */
class Reports
{
    public const NAMES = ['production', 'quality', 'fabric', 'stations', 'rework'];

    public function __construct(private readonly Cutting $cutting, private readonly FloorTracking $floor) {}

    /** @return array{columns: list<string>, rows: list<list<string|int|float|null>>} */
    public function build(string $name, string $from, string $to): array
    {
        return match ($name) {
            'production' => $this->production($from, $to),
            'quality' => $this->quality($from, $to),
            'stations' => $this->stations(),
            'rework' => $this->rework($from, $to),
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
     * Work in progress by station today, whatever the period.
     *
     * @return array{columns: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function stations(): array
    {
        $keys = array_keys([...config('stations.stations'), ...config('stations.qc_points'), 'packing' => '']);
        $rows = [];

        foreach (Order::query()->where('status', 'in_production')->orderBy('number')->get() as $order) {
            foreach ($this->floor->progress($order) as $s) {
                if (in_array($s['key'], $keys, true)) {
                    $rows[] = [(string) $order->getAttribute('number'), $s['label'], $s['in'], $s['out'], $s['rejected'], $s['wip']];
                }
            }
        }

        return ['columns' => ['Order', 'Station', 'Received', 'Passed', 'Scrapped', 'In progress'], 'rows' => $rows];
    }

    /**
     * Defects and how they ended, by line and station, for the checks made in the period.
     *
     * @return array{columns: list<string>, rows: list<list<string|int|float|null>>}
     */
    private function rework(string $from, string $to): array
    {
        $labels = (array) config('stations.qc_points');
        $rows = DB::select(<<<'SQL'
            select coalesce(l.code, '') as line, c.stage_key, o.number,
                   sum(c.checked)::int as checked, sum(c.defective)::int as defective,
                   coalesce(sum(d.reworked), 0)::int as reworked, coalesce(sum(d.recovered), 0)::int as recovered,
                   coalesce(sum(d.scrapped), 0)::int as scrapped,
                   (sum(c.defective) - coalesce(sum(d.reworked + d.recovered + d.scrapped), 0))::int as open
            from qc_checks c
            join orders o on o.id = c.order_id
            left join lines l on l.id = c.line_id
            left join (
                select qc_check_id, sum(reworked) as reworked, sum(recovered) as recovered, sum(scrapped) as scrapped
                from qc_defects group by qc_check_id
            ) d on d.qc_check_id = c.id
            where c.work_date between ? and ?
            group by l.code, c.stage_key, o.number
            order by 1, 2, 3
            SQL, [$from, $to]);

        return [
            'columns' => ['Line', 'Station', 'Order', 'Checked', 'Defective', 'Reworked', 'Recovered', 'Scrapped', 'Open'],
            'rows' => array_values(array_map(fn (object $r) => array_values([...(array) $r, 'stage_key' => $labels[$r->stage_key] ?? $r->stage_key]), $rows)),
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
