<?php

namespace App\Services;

use App\Models\Line;
use App\Models\LineAllocation;
use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Puts part of an order's stage on a line and works out its hourly target and finishing day. */
class LineLoading
{
    public function __construct(private readonly ProcessTemplates $templates) {}

    /** @param  array<string, mixed>  $data */
    public function allocate(array $data): LineAllocation
    {
        return DB::transaction(function () use ($data): LineAllocation {
            $order = Order::query()->lockForUpdate()->findOrFail($data['order_id']);
            $line = Line::query()->with(['section', 'machines'])->findOrFail($data['line_id']);

            if (! in_array($order->status, ['planned', 'in_production'], true)) {
                $this->refuse('order_id', 'Plan the order before loading it on a line.');
            }

            $stage = $this->templates->active($order)[$data['stage_key']] ?? null;

            if ($stage === null) {
                $this->refuse('stage_key', 'This order does not have that stage.');
            }

            if ($stage->outsourced) {
                $this->refuse('stage_key', 'This stage is done outside the factory.');
            }

            if (! $line->is_active || $line->section->stage_type !== $stage->type) {
                $this->refuse('line_id', 'Choose an active line of a section that does this kind of work.');
            }

            $loaded = (int) $order->allocations()->where('stage_key', $stage->key)->sum('quantity');
            $left = (int) $order->lines()->sum('quantity') - $loaded;

            if ($data['quantity'] > $left) {
                $this->refuse('quantity', "Only {$left} pieces of this stage are still to be loaded.");
            }

            $smv = $this->smv($order, $stage->key);
            $workers = $line->workers();
            $efficiency = (string) ($data['efficiency_percent'] ?? config('production.default_efficiency_percent'));
            $target = (int) ($data['hourly_target'] ?? ($smv === null ? 0 : self::hourlyTarget($workers, $efficiency, $smv)));

            if ($target < 1) {
                $this->refuse('hourly_target', $smv === null
                    ? 'The style has no standard time for this stage, so enter the hourly target.'
                    : 'The line has too few workers for a target. Set its operators, or enter the hourly target.');
            }

            $start = Carbon::parse($data['start_date']);

            return LineAllocation::query()->create([
                'order_id' => $order->id,
                'line_id' => $line->id,
                'stage_key' => $stage->key,
                'start_date' => $start,
                'end_date' => self::endDate($start, (int) $data['quantity'], $target),
                'quantity' => $data['quantity'],
                'smv' => $smv,
                'workers' => $workers,
                'efficiency_percent' => $efficiency,
                'hourly_target' => $target,
            ]);
        });
    }

    /** Standard minutes per piece of one stage of the order's style; null when none are entered. */
    public function smv(Order $order, string $stageKey): ?string
    {
        $sum = $order->style->operations()->where('stage_key', $stageKey)->sum('smv');

        return (float) $sum > 0 ? number_format((float) $sum, 3, '.', '') : null;
    }

    /** floor(workers x 60 x efficiency / SMV), in whole numbers so rounding cannot move it. */
    public static function hourlyTarget(int $workers, string $efficiencyPercent, string $smv): int
    {
        $efficiency = (int) round((float) $efficiencyPercent * 100);
        $minutes = (int) round((float) $smv * 1000);

        return intdiv($workers * 60 * $efficiency, 10 * $minutes);
    }

    /** The working day on which the quantity is finished, starting on `$start` or the next working day. */
    public static function endDate(Carbon $start, int $quantity, int $hourlyTarget): Carbon
    {
        $days = (int) ceil($quantity / ($hourlyTarget * config('production.hours_per_day')));
        $holidays = config('production.weekly_holidays');
        $day = $start->copy();

        if (count($holidays) >= 7 || $days > 3650) {
            throw ValidationException::withMessages(['quantity' => 'At this target the work would take more than ten years.']);
        }

        while (true) {
            if (! in_array($day->dayOfWeek, $holidays, true) && --$days === 0) {
                return $day;
            }

            $day->addDay();
        }
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
