<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderLine;
use App\Models\OrderPlan;
use App\Support\Audit;
use App\Support\SyncLines;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The order plan: material requirements with wastage, and the batches the pieces travel in. */
class OrderPlanner
{
    public function __construct(private readonly ProcessTemplates $templates) {}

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

            $requirements = $this->requirements($order);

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
     * Exact decimal arithmetic in the database: consumption x pieces x (1 + wastage), rounded up to 4 places.
     *
     * @return list<array{material_id: int, required_quantity: string}>
     */
    private function requirements(Order $order): array
    {
        return DB::table('order_bom_lines as b')
            ->join('order_lines as l', function ($join): void {
                $join->on('l.order_id', '=', 'b.order_id')
                    ->whereRaw('(b.colour_id is null or b.colour_id = l.colour_id)')
                    ->whereRaw('(b.size_id is null or b.size_id = l.size_id)');
            })
            ->where('b.order_id', $order->id)
            ->groupBy('b.material_id')
            ->orderBy('b.material_id')
            ->selectRaw('b.material_id, trunc(ceil(sum(b.consumption * l.quantity * (1 + b.wastage_percent / 100)) * 10000) / 10000, 4) as required_quantity')
            ->get()
            ->map(fn ($row) => ['material_id' => (int) $row->material_id, 'required_quantity' => (string) $row->required_quantity])
            ->all();
    }

    /** Each colour and size is cut into batches of `$size`; the remainder makes a smaller one. */
    private function batches(Order $order, int $size): void
    {
        $lines = $order->lines()
            ->join('sizes', 'sizes.id', '=', 'order_lines.size_id')
            ->orderBy('order_lines.colour_id')
            ->orderBy('sizes.sort_order')
            ->orderBy('sizes.id')
            ->get(['order_lines.*']);

        $count = $lines->sum(fn (OrderLine $l) => (int) ceil($l->quantity / $size));

        if ($count > config('orders.max_batches')) {
            throw ValidationException::withMessages(['batch_size' => "This would make {$count} batches. Use a larger batch size."]);
        }

        $rows = [];
        $number = 0;
        $now = now();

        foreach ($lines as $line) {
            for ($left = $line->quantity; $left > 0; $left -= $size) {
                $rows[] = [
                    'order_id' => $order->id, 'number' => ++$number, 'colour_id' => $line->colour_id, 'size_id' => $line->size_id,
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
