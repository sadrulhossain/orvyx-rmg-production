<?php

namespace App\Services;

use App\Models\DefectEntry;
use App\Models\Line;
use App\Models\LineAllocation;
use App\Models\LineHourOutput;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\StageCount;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * Line figures for one day, from the hourly totals. A line's output is what it passed on the stages of its own kind
 * of work. Hours worked are the hours with an entry, so a line is not judged for hours nobody has typed yet.
 */
class Analytics
{
    public function __construct(private readonly FloorTracking $floor, private readonly LineLoading $loading) {}

    /** Today where the factory is. */
    public static function today(): string
    {
        return now((string) Settings::get('timezone'))->format('Y-m-d');
    }

    /**
     * @param  Collection<int, Line>  $lines  with section and machines
     * @return list<array<string, mixed>>
     */
    public function lines(Collection $lines, string $date): array
    {
        $ids = $lines->pluck('id');
        $totals = LineHourOutput::query()->whereIn('line_id', $ids)->where('work_date', $date)->get()
            ->filter(fn (LineHourOutput $t) => $t->quantity_in + $t->quantity_out + $t->quantity_rejected + $t->quantity_reworked > 0);
        $allocations = LineAllocation::query()->whereIn('line_id', $ids)->where('start_date', '<=', $date)->where('end_date', '>=', $date)->get();
        $orderIds = $totals->pluck('order_id')->merge($allocations->pluck('order_id'))->unique()->values();
        $orders = Order::query()->with('style')->whereIn('id', $orderIds)->get()->keyBy('id');
        $types = OrderStage::query()->whereIn('order_id', $orderIds)->get()->mapWithKeys(fn (OrderStage $s) => ["{$s->order_id}:{$s->key}" => $s->type]);
        $defects = DefectEntry::query()->toBase()->whereIn('line_id', $ids)->where('work_date', $date)
            ->groupBy('line_id')->selectRaw('line_id, sum(quantity) as total')->pluck('total', 'line_id');
        $last = StageCount::query()->toBase()->whereIn('line_id', $ids)->where('work_date', $date)
            ->groupBy('line_id')->selectRaw('line_id, max(created_at) as at')->pluck('at', 'line_id');
        $smvs = [];

        return $lines->map(function (Line $line) use ($totals, $allocations, $orders, $types, $defects, $last, &$smvs): array {
            $type = $line->section->stage_type;
            $mine = $totals->where('line_id', $line->id);
            $own = $mine->filter(fn (LineHourOutput $t) => ($types["{$t->order_id}:{$t->stage_key}"] ?? null) === $type);
            $loaded = $allocations->where('line_id', $line->id);
            $expected = 0;
            $against = 0;
            $minutes = 0.0;
            $available = 0;

            foreach ($own->groupBy(fn (LineHourOutput $t) => "{$t->order_id}:{$t->stage_key}") as $key => $rows) {
                $first = $rows->firstOrFail();
                $allocation = $loaded->first(fn (LineAllocation $a) => "{$a->order_id}:{$a->stage_key}" === $key);
                $hours = $rows->pluck('hour')->unique()->count();
                $out = (int) $rows->sum('quantity_out');

                if ($allocation !== null) {
                    $expected += $allocation->hourly_target * $hours;
                    $against += $out;
                }

                $smvs[$key] ??= $this->loading->smv($orders[$first->order_id], $first->stage_key) ?? '';
                $smv = (float) ($allocation?->getAttribute('smv') ?? $smvs[$key]);

                if ($smv > 0) {
                    $minutes += $out * $smv;
                    $available += (int) ($allocation?->getAttribute('workers') ?? $line->workers()) * $hours * 60;
                }
            }

            // Pieces looked at: those through a quality check on the line, or its own output where it has none.
            $quality = $mine->filter(fn (LineHourOutput $t) => ($types["{$t->order_id}:{$t->stage_key}"] ?? null) === 'quality');
            $seen = $quality->isEmpty() ? $own : $quality;
            $checked = (int) $seen->sum('quantity_out') + (int) $seen->sum('quantity_rejected');
            $found = (int) ($defects[$line->id] ?? 0);

            return [
                'id' => $line->id,
                'code' => $line->code,
                'name' => $line->name,
                'section_id' => $line->section_id,
                'section_name' => $line->section->getAttribute('name'),
                'hours_worked' => $mine->pluck('hour')->unique()->count(),
                'output' => (int) $own->sum('quantity_out'),
                'expected' => $expected,
                'against_target' => $against,
                'attainment' => self::percent($against, $expected),
                'behind' => $expected > 0 && $against * 100 < $expected * (int) config('production.behind_target_percent'),
                'earned_minutes' => round($minutes, 1),
                'available_minutes' => $available,
                'efficiency' => self::percent($minutes, $available),
                'checked' => $checked,
                'defects' => $found,
                'dhu' => self::percent($found, $checked),
                'right_first_time' => $checked > 0 ? max(0, round(100 - $found * 100 / $checked, 1)) : null,
                'last_entry_at' => isset($last[$line->id]) ? now()->parse($last[$line->id])->toIso8601String() : null,
            ];
        })->values()->all();
    }

    /**
     * Output against target for each hour from the first entry to the last.
     *
     * @return list<array{hour: int, output: int, target: ?int}>
     */
    public function hours(Line $line, string $date): array
    {
        $totals = LineHourOutput::query()->where('line_id', $line->id)->where('work_date', $date)->get()
            ->filter(fn (LineHourOutput $t) => $t->quantity_in + $t->quantity_out > 0);

        if ($totals->isEmpty()) {
            return [];
        }

        $types = OrderStage::query()->whereIn('order_id', $totals->pluck('order_id'))->get()->mapWithKeys(fn (OrderStage $s) => ["{$s->order_id}:{$s->key}" => $s->type]);
        $own = $totals->filter(fn (LineHourOutput $t) => ($types["{$t->order_id}:{$t->stage_key}"] ?? null) === $line->section->stage_type);
        $targets = LineAllocation::query()->where('line_id', $line->id)->where('start_date', '<=', $date)->where('end_date', '>=', $date)->get()
            ->mapWithKeys(fn (LineAllocation $a) => ["{$a->order_id}:{$a->stage_key}" => $a->hourly_target]);

        return array_map(function (int $hour) use ($own, $targets): array {
            $rows = $own->where('hour', $hour);
            $worked = $rows->sum(fn (LineHourOutput $t) => $targets["{$t->order_id}:{$t->stage_key}"] ?? 0);
            $target = $rows->isEmpty() ? (int) $targets->max() : (int) $worked;

            return ['hour' => $hour, 'output' => (int) $rows->sum('quantity_out'), 'target' => $target > 0 ? $target : null];
        }, range((int) $totals->min('hour'), (int) $totals->max('hour')));
    }

    /**
     * The stage of each running order that holds the most work, when that is a large share of the order.
     *
     * @return list<array{order_id: int, order_number: string, stage: string, holding: int, ordered: int}>
     */
    public function bottlenecks(): array
    {
        $found = [];

        foreach (Order::query()->where('status', 'in_production')->withSum('lines', 'quantity')->orderBy('delivery_date')->get() as $order) {
            $ordered = (int) $order->getAttribute('lines_sum_quantity');
            $stage = collect($this->floor->progress($order))
                ->map(fn (array $s) => ['label' => $s['label'], 'holding' => (int) $s['waiting'] + $s['wip']])
                ->sortByDesc('holding')->first();

            if ($stage !== null && $ordered > 0 && $ordered * (int) config('production.bottleneck_percent') <= $stage['holding'] * 100) {
                $found[] = ['order_id' => $order->id, 'order_number' => (string) $order->getAttribute('number'), 'stage' => $stage['label'], 'holding' => $stage['holding'], 'ordered' => $ordered];
            }
        }

        return $found;
    }

    public static function percent(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? round($part * 100 / $whole, 1) : null;
    }
}
