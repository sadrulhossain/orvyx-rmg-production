<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderPlan;
use App\Support\Audit;
use App\Support\SyncLines;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The order plan: material requirements with wastage, and the batches the pieces travel in. */
class OrderPlanner
{
    public function __construct(private readonly ProcessTemplates $templates, private readonly Requirements $requirements) {}

    /**
     * Creates or rebuilds the plan and marks the order planned.
     *
     * @param  array<string, mixed>  $data  batch size and key dates
     */
    public function plan(Order $order, array $data): OrderPlan
    {
        return DB::transaction(function () use ($order, $data): OrderPlan {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($order->status, ['confirmed', 'planned'], true)) {
                throw ValidationException::withMessages(['order' => 'Only a confirmed or planned order can be planned.']);
            }

            $requirements = $this->requirements->forOrder($order, (int) ($data['batch_size'] ?? config('production.batch_size')));

            if ($requirements === []) {
                throw ValidationException::withMessages(['order' => 'The bill of materials does not cover any ordered colour and size.']);
            }

            $plan = OrderPlan::query()->firstOrNew(['order_id' => $order->id]);
            $plan->fill($data)->save();

            SyncLines::sync($plan->materials(), $requirements, ['material_id']);
            $this->batches($order, $plan->batch_size);
            $this->templates->copyTo($order);

            $order->update(['status' => 'planned']);

            return $plan;
        });
    }

    /** Removes the plan so quantities can change again. Material received stays. */
    public function unplan(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status !== 'planned') {
                throw ValidationException::withMessages(['order' => 'Only a planned order that has not started can be unplanned.']);
            }

            // A planned order has no cut lays: the first cut puts it in production.
            $order->lays->each->delete();
            $order->allocations->each->delete();
            $order->stages->each->delete();
            $order->batches()->delete();
            $order->plan?->delete();
            $order->update(['status' => 'confirmed']);
        });
    }

    /**
     * A batch is a pack of one colour in the order's size ratio. Each colour is cut into batches of `$size`; the last
     * one of a colour holds the remainder.
     */
    private function batches(Order $order, int $size): void
    {
        $colours = $order->lines()->groupBy('colour_id')->orderBy('colour_id')->selectRaw('colour_id, sum(quantity) as quantity')->get();

        $count = $colours->sum(fn ($c) => (int) ceil($c->quantity / $size));

        if ($count > config('orders.max_batches')) {
            throw ValidationException::withMessages(['batch_size' => "This would make {$count} batches. Use a larger batch size."]);
        }

        $rows = [];
        $number = 0;
        $now = now();

        foreach ($colours as $colour) {
            for ($left = (int) $colour->quantity; $left > 0; $left -= $size) {
                $rows[] = [
                    'order_id' => $order->id, 'number' => ++$number, 'colour_id' => $colour->colour_id, 'size_id' => null,
                    'quantity' => min($left, $size), 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }

        $order->batches()->delete();

        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('batches')->insert($chunk);
        }

        // Bulk writes skip model events, so the audit entry is written here.
        Audit::record('batches_generated', $order, [], ['batches' => $number, 'batch_size' => $size]);
    }
}
