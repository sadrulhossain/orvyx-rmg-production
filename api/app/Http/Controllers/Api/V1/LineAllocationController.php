<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Line;
use App\Models\LineAllocation;
use App\Models\Order;
use App\Models\OrderStage;
use App\Services\LineLoading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class LineAllocationController extends Controller
{
    /**
     * The loading board
     *
     * Active lines with their capacity, the work on them that has not ended before `from`, and the orders that can
     * be loaded.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('line_loading.view');
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d']]);
        $from = $request->query('from') ?? now()->format('Y-m-d');

        $allocations = LineAllocation::query()
            ->with(['order.stages', 'order.style'])
            ->where('end_date', '>=', $from)
            // A cancelled or finished order no longer occupies its lines.
            ->whereRelation('order', fn ($q) => $q->whereIn('status', ['planned', 'in_production']))
            ->orderBy('start_date')->orderBy('id')
            ->get()
            ->groupBy('line_id');

        return response()->json(['data' => [
            'from' => $from,
            'default_efficiency_percent' => config('production.default_efficiency_percent'),
            'lines' => Line::query()->with(['section', 'machines'])->where('is_active', true)->orderBy('code')->get()->map(fn (Line $line) => [
                'id' => $line->id,
                'code' => $line->code,
                'name' => $line->name,
                'section_name' => $line->section->name,
                'stage_type' => $line->section->stage_type,
                'workers' => $line->workers(),
                'allocations' => $this->rows($allocations->get($line->id, collect())->all()),
            ]),
            'orders' => Order::query()->with(['stages' => fn ($q) => $q->orderBy('sort')])->withSum('lines', 'quantity')
                ->whereIn('status', ['planned', 'in_production'])->orderBy('delivery_date')->get()->map(fn (Order $o) => [
                    'id' => $o->id,
                    'number' => $o->number,
                    'delivery_date' => $o->delivery_date->format('Y-m-d'),
                    'quantity' => (int) $o->getAttribute('lines_sum_quantity'),
                    'stages' => $o->stages->filter(fn (OrderStage $s) => $s->enabled && ! $s->outsourced)->values()
                        ->map(fn (OrderStage $s) => ['key' => $s->key, 'label' => $s->label, 'type' => $s->type]),
                ]),
        ]]);
    }

    /** Load part of an order's stage on a line */
    public function store(Request $request, LineLoading $loading): JsonResponse
    {
        Gate::authorize('line_loading.create');

        $allocation = $loading->allocate($request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'line_id' => ['required', 'integer', 'exists:lines,id'],
            'stage_key' => ['required', 'string', 'max:40'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'efficiency_percent' => ['nullable', 'numeric', 'between:1,150', 'decimal:0,2'],
            'hourly_target' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]));

        return response()->json(['data' => $this->rows([$allocation->load(['order.stages', 'order.style'])])[0]], 201);
    }

    /** Take an allocation off the line */
    public function destroy(LineAllocation $allocation): Response
    {
        Gate::authorize('line_loading.delete');
        $allocation->delete();

        return response()->noContent();
    }

    /**
     * @param  array<int, LineAllocation>  $allocations  of one line, ordered by start date
     * @return list<array<string, mixed>>
     */
    private function rows(array $allocations): array
    {
        return array_values(array_map(fn (LineAllocation $a) => [
            'id' => $a->id,
            'order_id' => $a->order_id,
            'order_number' => $a->order->number,
            'style_code' => $a->order->style->code,
            'stage' => $a->order->stages->firstWhere('key', $a->stage_key)->label ?? $a->stage_key,
            'quantity' => $a->quantity,
            'start_date' => $a->start_date->format('Y-m-d'),
            'end_date' => $a->end_date->format('Y-m-d'),
            'hourly_target' => $a->hourly_target,
            // Ends after the goods are due.
            'late' => $a->end_date->gt($a->order->delivery_date),
            // Shares days with other work on the same line.
            'overlaps' => collect($allocations)->contains(fn (LineAllocation $b) => $b->id !== $a->id && $b->start_date->lte($a->end_date) && $b->end_date->gte($a->start_date)),
        ], $allocations));
    }
}
