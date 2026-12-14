<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SavePlanRequest;
use App\Http\Requests\Api\V1\StoreMaterialReceiptRequest;
use App\Models\Batch;
use App\Models\MaterialReceipt;
use App\Models\Order;
use App\Services\OrderPlanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderPlanController extends Controller
{
    /**
     * Show the order plan
     *
     * Key dates, each material's requirement against what has been received, and the receipts. `plan` is null until saved.
     */
    public function show(Order $order): JsonResponse
    {
        Gate::authorize('order_plans.view');

        return $this->answer($order);
    }

    /** Create or rebuild the plan: requirements and batches */
    public function save(SavePlanRequest $request, Order $order, OrderPlanner $planner): JsonResponse
    {
        $planner->plan($order, $request->validated());

        return $this->answer($order->refresh());
    }

    /** Remove the plan of an order that has not started */
    public function destroy(Order $order, OrderPlanner $planner): Response
    {
        Gate::authorize('order_plans.delete');
        $planner->unplan($order);

        return response()->noContent();
    }

    /** List the order's batches, 15 per page */
    public function batches(Order $order): JsonResponse
    {
        Gate::authorize('order_plans.view');

        $page = Batch::query()->where('order_id', $order->id)->with(['colour', 'size'])->orderBy('number')->paginate(15);

        return response()->json([
            'data' => collect($page->items())->map(fn (Batch $b) => [
                'number' => $b->number, 'colour' => $b->colour->name, 'size' => $b->size?->code, 'quantity' => $b->quantity,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Record material received for the order */
    public function receive(StoreMaterialReceiptRequest $request, Order $order): JsonResponse
    {
        if (! $order->isOpen() || $order->status === 'draft') {
            throw ValidationException::withMessages(['order' => 'Material is received for confirmed, unfinished orders.']);
        }

        $order->receipts()->create($request->validated());

        return $this->answer($order)->setStatusCode(201);
    }

    /** Delete a receipt entered by mistake */
    public function removeReceipt(MaterialReceipt $receipt): Response
    {
        Gate::authorize('material_readiness.delete');

        if (! $receipt->order?->isOpen()) {
            throw ValidationException::withMessages(['receipt' => 'The order is closed or cancelled.']);
        }

        $receipt->delete();

        return response()->noContent();
    }

    private function answer(Order $order): JsonResponse
    {
        $plan = $order->plan()->first();

        // Computed in the database to keep the decimals exact.
        $materials = $plan === null ? [] : DB::select(<<<'SQL'
            select p.material_id, m.code, m.name, u.code as unit_code, p.required_quantity, p.raw_quantity, p.rounding_loss,
                   p.purchase_quantity, pu.code as purchase_unit_code, p.inputs,
                   coalesce(r.total, 0)::numeric(18,4) as received_quantity,
                   greatest(p.required_quantity - coalesce(r.total, 0), 0)::numeric(18,4) as shortage_quantity
            from plan_materials p
            join materials m on m.id = p.material_id
            join units u on u.id = m.unit_id
            left join units pu on pu.id = p.purchase_unit_id
            left join (select material_id, sum(quantity) as total from material_readiness where order_id = ? group by material_id) r
                on r.material_id = p.material_id
            where p.order_plan_id = ?
            order by m.code
            SQL, [$order->id, $plan->id]);

        return response()->json(['data' => [
            'status' => $order->status,
            'plan' => $plan === null ? null : [
                'batch_size' => $plan->batch_size,
                'material_need_by' => $plan->material_need_by->format('Y-m-d'),
                'cutting_start' => $plan->cutting_start->format('Y-m-d'),
                'sewing_start' => $plan->sewing_start?->format('Y-m-d'),
                'finishing_start' => $plan->finishing_start?->format('Y-m-d'),
            ],
            'default_batch_size' => config('production.batch_size'),
            'batches' => $order->batches()->count(),
            'size_ratio' => $order->size_ratio ?? [],
            'materials' => array_map(function (object $m): object {
                $m->inputs = $m->inputs === null ? [] : json_decode($m->inputs, true);

                return $m;
            }, $materials),
            'receipts' => $order->receipts()->with('material')->orderByDesc('received_on')->orderByDesc('id')->get()
                ->map(fn (MaterialReceipt $r) => [
                    'id' => $r->id, 'material_id' => $r->material_id, 'material_code' => $r->material->code,
                    'quantity' => $r->quantity, 'received_on' => $r->received_on->format('Y-m-d'), 'note' => $r->note,
                ]),
        ]]);
    }
}
