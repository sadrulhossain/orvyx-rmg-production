<?php

namespace App\Services;

use App\Models\Bundle;
use App\Models\LineHourOutput;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\ReworkJob;
use App\Models\StageCount;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The stage ledger. Per stage: work in progress = in - out - rejected. A stage receives no more than the stages
 * before it passed, and passes or rejects no more than it received. Cutting's output is the pieces in bundles.
 */
class FloorTracking
{
    private const COLUMNS = ['quantity_in', 'quantity_out', 'quantity_rejected', 'quantity_reworked'];

    public function __construct(private readonly ProcessTemplates $templates) {}

    /**
     * Runs a floor write on a locked order and refuses it if the flow no longer adds up.
     *
     * @template T
     *
     * @param  Closure(Order): T  $write
     * @return T
     */
    public function onOrder(int $orderId, Closure $write): mixed
    {
        return DB::transaction(function () use ($orderId, $write): mixed {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if (! in_array($order->status, ['planned', 'in_production'], true)) {
                $this->refuse('order_id', 'Floor work is recorded for planned orders and orders in production.');
            }

            $result = $write($order);
            $this->check($order);

            if ($order->status === 'planned') {
                $order->update(['status' => 'in_production']);
            }

            return $result;
        });
    }

    public function stage(Order $order, string $key): OrderStage
    {
        return $this->templates->active($order)[$key] ?? $this->refuse('stage_key', 'This order does not have that stage.');
    }

    /** The order's bundle named by a ticket code such as `PO-1#3`. */
    public function bundle(Order $order, ?string $code): ?Bundle
    {
        if ($code === null || $code === '') {
            return null;
        }

        $prefix = "{$order->number}#";
        $number = str_starts_with($code, $prefix) ? substr($code, strlen($prefix)) : '';
        $found = ctype_digit($number) && strlen($number) < 10 ? $order->bundles()->where('number', (int) $number)->first() : null;

        return $found ?? $this->refuse('bundle_code', 'This order has no such bundle.');
    }

    /** @param  array<string, mixed>  $data */
    public function add(array $data): StageCount
    {
        $count = StageCount::query()->create($data);
        $this->total($count, 1);

        return $count;
    }

    public function remove(StageCount $count): void
    {
        $this->total($count, -1);
        $count->delete();
    }

    private function total(StageCount $count, int $sign): void
    {
        if ($count->line_id === null) {
            return;
        }

        $row = LineHourOutput::query()->firstOrNew([
            'line_id' => $count->line_id, 'order_id' => $count->order_id, 'stage_key' => $count->stage_key,
            'work_date' => $count->work_date->format('Y-m-d'), 'hour' => $count->hour,
        ]);

        foreach (self::COLUMNS as $column) {
            $row->setAttribute($column, (int) $row->getAttribute($column) + $sign * (int) $count->getAttribute($column));
        }

        $row->save();
    }

    /**
     * Counts, work in progress and what is waiting, stage by stage.
     *
     * @return list<array{key: string, label: string, type: string, outsourced: bool, in: int, out: int, rejected: int, reworked: int, in_rework: int, wip: int, waiting: ?int}>
     */
    public function progress(Order $order): array
    {
        $all = $order->stages()->orderBy('sort')->get()->keyBy('key');
        $sums = StageCount::query()->toBase()->where('order_id', $order->id)->groupBy('stage_key')
            ->selectRaw('stage_key, sum(quantity_in) as i, sum(quantity_out) as o, sum(quantity_rejected) as r, sum(quantity_reworked) as w')
            ->get()->keyBy('stage_key');
        $rework = ReworkJob::query()->toBase()->where('order_id', $order->id)->where('status', 'open')
            ->groupBy('from_stage')->selectRaw('from_stage, sum(quantity) as total')->pluck('total', 'from_stage');
        $cut = (int) $order->bundles()->sum('quantity');

        $passed = fn (OrderStage $s): int => $s->type === 'cutting' ? $cut : (int) ($sums->get($s->key)->o ?? 0);

        // The stages that feed a stage, looking through those that are switched off.
        $feeders = function (OrderStage $stage) use (&$feeders, $all): array {
            $found = [];

            foreach ($stage->after as $key) {
                $before = $all->get($key);

                if ($before !== null) {
                    $found = [...$found, ...($before->enabled ? [$before] : $feeders($before))];
                }
            }

            return $found;
        };

        $rows = [];

        foreach ($all->where('enabled', true) as $stage) {
            $sum = $sums->get($stage->key);
            $before = array_map($passed, $feeders($stage));
            $cutting = $stage->type === 'cutting';
            $in = $cutting ? $cut : (int) ($sum->i ?? 0);
            $out = $passed($stage);
            $rejected = (int) ($sum->r ?? 0);

            $rows[] = [
                'key' => $stage->key,
                'label' => $stage->label,
                'type' => $stage->type,
                'outsourced' => $stage->outsourced,
                'in' => $in,
                'out' => $out,
                'rejected' => $rejected,
                'reworked' => (int) ($sum->w ?? 0),
                'in_rework' => (int) ($rework[$stage->key] ?? 0),
                'wip' => $cutting ? 0 : $in - $out - $rejected,
                // Null for a first stage: nothing in the system limits what it may take.
                'waiting' => $cutting || $before === [] ? null : min($before) - $in,
            ];
        }

        return $rows;
    }

    /** Refuses the surrounding transaction when a stage would hold less than nothing. */
    public function check(Order $order): void
    {
        foreach ($this->progress($order) as $row) {
            if ($row['waiting'] !== null && $row['waiting'] < 0) {
                $this->refuse('quantity', "{$row['label']} would receive more than the stages before it have passed.");
            }

            if ($row['wip'] - $row['in_rework'] < 0) {
                $this->refuse('quantity', "{$row['label']} would pass or reject more than it has received, counting pieces in rework.");
            }
        }
    }

    /** A bundle goes through a stage once. */
    public function checkBundle(Bundle $bundle, string $stageKey): void
    {
        $sum = StageCount::query()->toBase()->where('bundle_id', $bundle->id)->where('stage_key', $stageKey)
            ->selectRaw('coalesce(sum(quantity_in), 0) as i, coalesce(sum(quantity_out + quantity_rejected), 0) as o')->first();

        if ($sum !== null && ($sum->i > $bundle->quantity || $sum->o > $bundle->quantity)) {
            $this->refuse('bundle_code', "This bundle has {$bundle->quantity} pieces and this stage would count more.");
        }
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
