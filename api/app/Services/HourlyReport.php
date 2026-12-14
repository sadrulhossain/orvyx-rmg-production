<?php

namespace App\Services;

use App\Models\HourlyCount;
use App\Models\Line;
use App\Models\MachineAssignment;
use App\Models\Order;
use App\Models\OrderLineSetup;
use App\Support\OrderSplit;
use App\Support\Settings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The hourly production report of a line on an order, from what the line supervisor types each hour.
 *
 * Overtime output counts in the totals, but overtime hours are never counted as hours spent: the current rate is the
 * total output over the regular hours that have an entry.
 */
class HourlyReport
{
    private const OPEN = ['confirmed', 'planned', 'in_production'];

    /**
     * The hours of a day as columns: regular, break or overtime.
     *
     * @return list<array{hour: int, kind: string}>
     */
    public function calendar(): array
    {
        $breaks = [];

        foreach ([1, 2] as $n) {
            $from = (int) Settings::get("break{$n}_start_hour");
            $to = (int) Settings::get("break{$n}_end_hour");

            for ($h = $from; $h < $to; $h++) {
                $breaks[$h] = true;
            }
        }

        $columns = [];

        for ($h = (int) Settings::get('shift_start_hour'); $h < (int) Settings::get('shift_end_hour'); $h++) {
            $columns[$h] = ['hour' => $h, 'kind' => isset($breaks[$h]) ? 'break' : 'regular'];
        }

        for ($h = (int) Settings::get('overtime_start_hour'); $h < (int) Settings::get('overtime_end_hour'); $h++) {
            $columns[$h] ??= ['hour' => $h, 'kind' => 'overtime'];
        }

        ksort($columns);

        return array_values($columns);
    }

    /**
     * Records the pieces a line made in one hour, replacing an earlier entry for that hour.
     *
     * @param  array{order_id: int, line_id: int, work_date: string, hour: int, quantity: int}  $data
     */
    public function record(array $data, ?int $userId): HourlyCount
    {
        return DB::transaction(function () use ($data, $userId): HourlyCount {
            $order = Order::query()->with('style')->lockForUpdate()->findOrFail($data['order_id']);
            $setup = OrderLineSetup::query()->where(['order_id' => $order->id, 'line_id' => $data['line_id']])->first();

            if (! in_array($order->status, self::OPEN, true)) {
                $this->refuse('order_id', 'Hours are entered for confirmed, planned and running orders.');
            }

            if ($setup === null) {
                $this->refuse('line_id', 'This order is not set up on this line.');
            }

            $date = (string) $data['work_date'];

            if ($date < $setup->start_date->format('Y-m-d') || $date > $setup->end_date->format('Y-m-d')) {
                $this->refuse('work_date', "The setup of this line runs from {$setup->start_date->format('Y-m-d')} to {$setup->end_date->format('Y-m-d')}.");
            }

            $column = collect($this->calendar())->firstWhere('hour', (int) $data['hour']);

            if ($column === null || $column['kind'] === 'break') {
                $this->refuse('hour', $column === null ? 'This hour is outside the shift and the overtime hours.' : 'This hour is a break.');
            }

            $count = HourlyCount::query()->firstOrNew(['order_id' => $order->id, 'line_id' => $data['line_id'], 'work_date' => $date, 'hour' => (int) $data['hour']]);
            $count->fill([
                'garment_type' => $order->style->garment_type,
                'day_number' => (int) $setup->start_date->diffInDays(Carbon::parse($date)) + 1,
                'quantity' => (int) $data['quantity'],
                'overtime' => $column['kind'] === 'overtime',
                'machines_assigned' => $this->assigned((int) $data['line_id'], $date),
                'machines_planned' => (int) DB::table('order_line_setup_machines as m')->join('order_line_setup_processes as p', 'p.id', '=', 'm.order_line_setup_process_id')
                    ->where('p.order_line_setup_id', $setup->id)->sum('m.quantity'),
                'user_id' => $userId,
            ])->save();

            return $count;
        });
    }

    public function remove(HourlyCount $count): void
    {
        $count->delete();
    }

    /**
     * A line's report on an order: a row per day, a column per hour, and the figures under it.
     *
     * @return array<string, mixed>
     */
    public function report(OrderLineSetup $setup): array
    {
        $setup->loadMissing(['order', 'line']);
        $calendar = $this->calendar();
        $kinds = array_column($calendar, 'kind', 'hour');
        $counts = HourlyCount::query()->where(['order_id' => $setup->order_id, 'line_id' => $setup->line_id])->get();
        $byDay = $counts->groupBy(fn (HourlyCount $c) => $c->work_date->format('Y-m-d'));

        $start = Carbon::parse($setup->start_date->format('Y-m-d'));
        $days = (int) $start->diffInDays(Carbon::parse($setup->end_date->format('Y-m-d'))) + 1;
        $rows = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i)->format('Y-m-d');
            $cells = ($byDay[$date] ?? collect())->mapWithKeys(fn (HourlyCount $c) => [$c->hour => ['id' => $c->id, 'quantity' => $c->quantity]]);
            $rows[] = ['day' => $i + 1, 'date' => $date, 'cells' => $cells, 'total' => (int) $cells->sum('quantity')];
        }

        $perDay = (int) Settings::get('production_hours_per_day');
        $expected = $this->share($setup);
        $total = (int) $counts->sum('quantity');
        $spent = $counts->filter(fn (HourlyCount $c) => ($kinds[$c->hour] ?? null) === 'regular')->count();
        $totalHours = $days * $perDay;
        $remainingHours = max($totalHours - $spent, 0);
        $remaining = max($expected - $total, 0);

        return [
            'setup_id' => $setup->id,
            'order_id' => $setup->order_id,
            'order_number' => $setup->order->number,
            'line_id' => $setup->line_id,
            'line_code' => $setup->line->code,
            'calendar' => $calendar,
            'days' => $rows,
            'summary' => [
                'expected' => $expected,
                'total_output' => $total,
                'remaining' => $remaining,
                'total_hours' => $totalHours,
                'hours_spent' => $spent,
                'remaining_hours' => $remainingHours,
                'target_per_hour' => $this->rate($expected, $totalHours),
                'target_override' => $setup->target_override,
                'current_per_hour' => $this->rate($total, $spent),
                'required_per_hour' => $this->rate($remaining, $remainingHours),
            ],
        ];
    }

    /**
     * Every line's hours on one day, side by side, with a total.
     *
     * @param  list<int>|null  $lineIds  only these lines; null for every line
     * @return array<string, mixed>
     */
    public function daily(string $date, ?array $lineIds = null): array
    {
        $calendar = $this->calendar();
        $counts = HourlyCount::query()->where('work_date', $date)->when($lineIds !== null, fn (Builder $q) => $q->whereIn('line_id', $lineIds))->get();
        $lines = Line::query()->whereIn('id', $counts->pluck('line_id')->unique())->orderBy('code')->get();

        $rows = $lines->map(function (Line $line) use ($counts): array {
            $mine = $counts->where('line_id', $line->id);

            return [
                'line_id' => $line->id,
                'line_code' => $line->code,
                'cells' => $mine->groupBy('hour')->map(fn ($g) => (int) $g->sum('quantity')),
                'total' => (int) $mine->sum('quantity'),
            ];
        })->values();

        return ['date' => $date, 'calendar' => $calendar, 'lines' => $rows, 'total' => (int) $rows->sum('total')];
    }

    /** The line's share of the order quantity: split evenly over the order's lines, the rest to the first. */
    public function share(OrderLineSetup $setup): int
    {
        $ids = OrderLineSetup::query()->where('order_id', $setup->order_id)->orderBy('id')->pluck('id')->all();
        $quantity = (int) $setup->order->lines()->sum('quantity');

        return OrderSplit::share($quantity, array_fill_keys($ids, 1))[$setup->id] ?? 0;
    }

    /** Pieces an hour to two places, or nothing when no hour divides it. */
    private function rate(int $pieces, int $hours): ?string
    {
        return $hours === 0 ? null : (string) BigDecimal::of($pieces)->dividedBy($hours, 2, RoundingMode::HalfUp);
    }

    private function assigned(int $lineId, string $date): int
    {
        return MachineAssignment::query()->where('start_date', '<=', $date)->where('end_date', '>=', $date)
            ->whereHas('plan', fn (Builder $q) => $q->where('line_id', $lineId))->distinct()->count('machine_id');
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
