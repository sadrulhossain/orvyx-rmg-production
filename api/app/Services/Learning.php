<?php

namespace App\Services;

use App\Models\HourlyCount;
use App\Models\Order;
use App\Models\OrderLineSetup;
use App\Models\PlannerValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What finished orders of a garment type teach: the normal output of a line per hour, the machine-minutes a piece takes
 * on each process (MMP = machines x 60 / line output per hour, the best over the orders) and the ramp-up (output of
 * day d as a percent of the daily target). A value the planner typed replaces the learned one. Nothing is stored or
 * sent anywhere; a value without data is absent.
 *
 * These are estimates, so they are worked in floating point and rounded for showing.
 *
 * @phpstan-type Value array{value: float, learned: float|null, typed: float|null, orders: int}
 * @phpstan-type Values array{rate: Value|null, steady: float, mmp: array<string, Value>, smv: array<string, Value>, ramp: array<int, Value>}
 * @phpstan-type Sample array{rate: float, mmp: array<string, float>, ramp: array<int, float>, steady: float}
 */
class Learning
{
    public function __construct(private readonly HourlyReport $report) {}

    /** @return Values */
    public function values(string $garmentType): array
    {
        $samples = $this->samples($garmentType);
        $typed = PlannerValue::query()->where('garment_type', $garmentType)->get()->groupBy('kind')
            ->map(fn (Collection $rows) => $rows->mapWithKeys(fn (PlannerValue $v) => [$v->subject => (float) $v->value])->all());

        $rates = array_column($samples, 'rate');
        $mmp = [];
        $ramp = [];

        foreach ($samples as $sample) {
            foreach ($sample['mmp'] as $key => $value) {
                $mmp[$key][] = $value;
            }

            foreach ($sample['ramp'] as $day => $value) {
                $ramp[$day][] = $value;
            }
        }

        ksort($ramp);

        $merge = function (array $learned, array $own, callable $pick): array {
            $out = [];

            foreach (array_keys($learned + $own) as $key) {
                $from = isset($learned[$key]) ? (float) $pick($learned[$key]) : null;
                $out[$key] = ['value' => $own[$key] ?? (float) $from, 'learned' => $from, 'typed' => $own[$key] ?? null, 'orders' => count($learned[$key] ?? [])];
            }

            return $out;
        };

        $mean = fn (array $v): float => array_sum($v) / count($v);

        return [
            'rate' => $merge($rates === [] ? [] : ['' => $rates], $typed['rate'] ?? [], $mean)[''] ?? null,
            'steady' => $samples === [] ? 100.0 : $mean(array_column($samples, 'steady')),
            'mmp' => $merge($mmp, $typed['mmp'] ?? [], fn (array $v): float => min($v)),
            'smv' => $merge([], $typed['smv'] ?? [], $mean),
            'ramp' => $merge($ramp, $typed['ramp'] ?? [], $mean),
        ];
    }

    /**
     * Share of the normal rate a line reaches on each of its days: the ramp profile against its own steady level.
     *
     * @param  Values  $values
     * @return list<float>
     */
    public function factors(array $values, int $days): array
    {
        $factors = [];

        for ($day = 1; $day <= $days; $day++) {
            $ramp = $values['ramp'][$day]['value'] ?? null;
            $factors[] = $ramp === null || $values['steady'] <= 0 ? 1.0 : min($ramp / $values['steady'], 1.0);
        }

        return $factors;
    }

    /**
     * Lines needed = quantity / (days x hours x normal rate), and the same with the slow first days.
     *
     * @param  Values  $values
     * @return array{rate: float, orders: int, lines_needed: float, lines_with_ramp: float|null}|null
     */
    public function lines(array $values, int $quantity, int $days, int $hours): ?array
    {
        $rate = $values['rate']['value'] ?? 0;

        if ($rate <= 0 || $days < 1 || $hours < 1) {
            return null;
        }

        $full = array_sum($this->factors($values, $days));

        return [
            'rate' => round($rate, 2),
            'orders' => $values['rate']['orders'],
            'lines_needed' => round($quantity / ($days * $hours * $rate), 2),
            'lines_with_ramp' => $values['ramp'] === [] || $full <= 0 ? null : round($quantity / ($full * $hours * $rate), 2),
        ];
    }

    /**
     * Each process of a line against a target per hour. Line capacity is the lowest process capacity.
     *
     * @param  Values  $values
     * @return array{processes: list<array<string, mixed>>, capacity: float|null, bottleneck: string|null}
     */
    public function processes(array $values, OrderLineSetup $setup, ?int $target): array
    {
        $rows = [];
        $capacity = null;
        $bottleneck = null;
        // Pieces made in the regular hours entered, and those hours: what standard minutes are measured against.
        $counts = HourlyCount::query()->where(['order_id' => $setup->order_id, 'line_id' => $setup->line_id, 'overtime' => false])->get();
        $pieces = (int) $counts->sum('quantity');

        foreach ($setup->processes as $process) {
            $mmp = $values['mmp'][$process->process_key] ?? null;
            $smv = $values['smv'][$process->process_key]['value'] ?? null;

            if (($mmp === null || $mmp['value'] <= 0) && $smv === null) {
                continue;
            }

            $minutes = $mmp !== null && $mmp['value'] > 0 ? $mmp['value'] : null;
            $allocated = (int) $process->machines->sum('quantity');
            $needed = $minutes === null || $target === null ? null : (int) ceil(round($target * $minutes / 60, 3));
            $can = $minutes === null || $allocated === 0 ? null : round($allocated * 60 / $minutes, 2);

            if ($can !== null && ($capacity === null || $can < $capacity)) {
                [$capacity, $bottleneck] = [$can, $process->name];
            }

            $rows[] = [
                'process_key' => $process->process_key,
                'name' => $process->name,
                'mmp' => $minutes === null ? null : round($minutes, 2),
                'orders' => $mmp['orders'] ?? 0,
                'allocated' => $allocated,
                'needed' => $needed,
                'difference' => $needed === null ? null : $needed - $allocated,
                'balance' => $needed === null || $allocated === 0 ? null : round($needed / $allocated, 2),
                'capacity' => $can,
                // pieces x SMV / (operators x minutes).
                'efficiency' => $smv === null || $process->operators === 0 || $counts->isEmpty() ? null : round($pieces * $smv / ($process->operators * $counts->count() * 60) * 100, 1),
                'observed_efficiency' => $minutes === null || $smv === null ? null : round($smv / $minutes * 100, 1),
            ];
        }

        return ['processes' => $rows, 'capacity' => $capacity, 'bottleneck' => $bottleneck];
    }

    /**
     * Expected cumulative output of a line day by day, beside what it made. Nothing without a normal rate.
     *
     * @param  Values  $values
     * @return list<array{day: int, date: string, expected: int, actual: int|null}>
     */
    public function cumulative(array $values, OrderLineSetup $setup, int $hours): array
    {
        $rate = $values['rate']['value'] ?? 0;

        if ($rate <= 0) {
            return [];
        }

        $start = Carbon::parse($setup->start_date->format('Y-m-d'));
        $days = (int) $start->diffInDays(Carbon::parse($setup->end_date->format('Y-m-d'))) + 1;
        $share = $this->report->share($setup);
        $made = HourlyCount::query()->where(['order_id' => $setup->order_id, 'line_id' => $setup->line_id])->get()
            ->groupBy(fn (HourlyCount $c) => $c->work_date->format('Y-m-d'))->map(fn (Collection $day) => (int) $day->sum('quantity'));
        $last = $made->keys()->max();
        $expected = 0.0;
        $actual = 0;
        $rows = [];

        foreach ($this->factors($values, $days) as $i => $factor) {
            $date = $start->copy()->addDays($i)->format('Y-m-d');
            $expected = min($expected + $hours * $rate * $factor, (float) $share);
            $actual += $made[$date] ?? 0;
            $rows[] = ['day' => $i + 1, 'date' => $date, 'expected' => (int) round($expected), 'actual' => $last !== null && $date <= $last ? $actual : null];
        }

        return $rows;
    }

    /**
     * One sample per finished order that has hourly counts and line setups; lines of an order are averaged.
     *
     * @return list<Sample>
     */
    private function samples(string $garmentType): array
    {
        $orders = Order::query()->with(['lineSetups.processes.machines', 'lines'])
            ->whereIn('status', config('learning.finished'))->where('is_abnormal', false)
            ->whereIn('id', HourlyCount::query()->where('garment_type', $garmentType)->select('order_id'))
            ->whereHas('lineSetups', fn (Builder $q) => $q)->get();
        $samples = [];

        foreach ($orders as $order) {
            $lines = [];

            foreach ($order->lineSetups as $setup) {
                $setup->setRelation('order', $order);
                $line = $this->line($setup);

                if ($line !== null) {
                    $lines[] = $line;
                }
            }

            if ($lines !== []) {
                $samples[] = [
                    'rate' => array_sum(array_column($lines, 'rate')) / count($lines),
                    'steady' => array_sum(array_column($lines, 'steady')) / count($lines),
                    'mmp' => $this->average(array_column($lines, 'mmp')),
                    'ramp' => $this->average(array_column($lines, 'ramp')),
                ];
            }
        }

        return $samples;
    }

    /** @return Sample|null */
    private function line(OrderLineSetup $setup): ?array
    {
        $days = HourlyCount::query()->where(['order_id' => $setup->order_id, 'line_id' => $setup->line_id])->orderBy('work_date')->get()
            ->groupBy(fn (HourlyCount $c) => $c->work_date->format('Y-m-d'))->values()
            ->map(fn (Collection $day) => [
                'output' => (int) $day->sum('quantity'),
                'regular' => (int) $day->where('overtime', false)->sum('quantity'),
                'hours' => $day->where('overtime', false)->count(),
            ]);

        $rates = $days->filter(fn (array $d) => $d['hours'] > 0)->map(fn (array $d) => $d['regular'] / $d['hours']);
        $best = (float) ($rates->max() ?? 0);

        if ($best <= 0) {
            return null;
        }

        $from = (int) $rates->filter(fn (float|int $r) => $r >= $best * config('learning.steady_percent') / 100)->keys()->first();
        $steady = $days->slice($from)->filter(fn (array $d) => $d['hours'] > 0);
        $rate = $steady->sum('regular') / $steady->sum('hours');

        $length = (int) Carbon::parse($setup->start_date->format('Y-m-d'))->diffInDays(Carbon::parse($setup->end_date->format('Y-m-d'))) + 1;
        $target = $this->report->share($setup) / $length;
        $ramp = [];

        foreach ($days as $i => $day) {
            if ($target > 0) {
                $ramp[$i + 1] = $day['output'] / $target * 100;
            }
        }

        $mmp = [];

        foreach ($setup->processes as $process) {
            $machines = (int) $process->machines->sum('quantity');

            if ($machines > 0 && $rate > 0) {
                $mmp[$process->process_key] = $machines * 60 / $rate;
            }
        }

        return [
            'rate' => (float) $rate,
            'mmp' => $mmp,
            'ramp' => $ramp,
            'steady' => $target > 0 ? (float) $steady->avg('output') / $target * 100 : 100.0,
        ];
    }

    /**
     * @template K of array-key
     *
     * @param  list<array<K, float>>  $rows
     * @return array<K, float>
     */
    private function average(array $rows): array
    {
        $all = [];

        foreach ($rows as $row) {
            foreach ($row as $key => $value) {
                $all[$key][] = $value;
            }
        }

        return array_map(fn (array $v): float => array_sum($v) / count($v), $all);
    }
}
