<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BuyerReturn;
use App\Models\Carton;
use App\Models\CartonLine;
use App\Models\Line;
use App\Models\Order;
use App\Models\PackingList;
use App\Services\Packing;
use App\Support\LineScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PackingController extends Controller
{
    public function __construct(private readonly Packing $packing) {}

    /** Orders being packed or shipped, the earliest delivery first */
    public function orders(): JsonResponse
    {
        Gate::authorize('cartons.view');

        return response()->json(['data' => DB::select(<<<'SQL'
            select o.id, o.number, o.status, s.code as style_code, o.delivery_date,
                   coalesce((select sum(quantity) from order_lines where order_id = o.id), 0)::int as ordered,
                   coalesce((select sum(pieces) from cartons where order_id = o.id), 0)::int as packed,
                   coalesce((select sum(c.pieces) from cartons c join deliveries_out d on d.packing_list_id = c.packing_list_id where c.order_id = o.id), 0)::int as shipped
            from orders o
            join styles s on s.id = o.style_id
            where o.status in ('in_production', 'packed', 'delivered')
            order by o.status = 'delivered', o.delivery_date, o.number
            SQL)]);
    }

    /** An order's packing: its rule, packed against ordered, cartons, packing lists, deliveries and returns */
    public function show(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('cartons.view');

        $ids = LineScope::ids($request->user());
        $rule = $order->packingRule()->first();
        $lines = $order->lines()->with(['colour', 'size'])->get();
        $cartons = $order->cartons()->with(['lines.colour', 'lines.size'])->orderBy('number')->get();
        $lists = $order->packingLists()->with(['delivery.returns'])->orderBy('number')->get();
        $packed = $cartons->flatMap(fn (Carton $c) => $c->lines)->groupBy(fn (CartonLine $l) => "{$l->colour_id}:{$l->size_id}");

        return response()->json(['data' => [
            'order' => ['id' => $order->id, 'number' => $order->number, 'status' => $order->status, 'style_code' => $order->style->code],
            'rule' => $rule === null ? null : [
                'method' => $rule->method,
                'method_label' => config("orders.packing_methods.{$rule->method}"),
                'pieces_per_carton' => $rule->pieces_per_carton,
                'size_ratio' => $rule->size_ratio ?? [],
                'instructions' => $rule->instructions,
            ],
            'colours' => $lines->unique('colour_id')->values()->map(fn ($l) => ['id' => $l->colour_id, 'name' => $l->colour->name]),
            'sizes' => $lines->unique('size_id')->sortBy('size.sort_order')->values()->map(fn ($l) => ['id' => $l->size_id, 'code' => $l->size->code]),
            'counts' => $lines->map(fn ($l) => [
                'colour_id' => $l->colour_id,
                'size_id' => $l->size_id,
                'ordered' => (int) $l->quantity,
                'packed' => (int) ($packed->get("{$l->colour_id}:{$l->size_id}")?->sum('quantity') ?? 0),
            ]),
            'packing_lines' => Line::query()->where('is_active', true)->whereRelation('section', 'stage_type', 'packing')
                ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('code')->get(['id', 'code', 'name']),
            'cartons' => $cartons->map(fn (Carton $c) => [
                ...$this->carton($c),
                'packing_list_id' => $c->getAttribute('packing_list_id'),
            ]),
            'lists' => $lists->map(fn (PackingList $list) => [
                'id' => $list->id,
                'number' => $list->number,
                'cartons' => $cartons->where('packing_list_id', $list->id)->count(),
                'pieces' => (int) $cartons->where('packing_list_id', $list->id)->sum('pieces'),
                'delivery' => $list->delivery === null ? null : [
                    'id' => $list->delivery->id,
                    'delivery_date' => $list->delivery->delivery_date->format('Y-m-d'),
                    'destination' => $list->delivery->getAttribute('destination'),
                    'returns' => $list->delivery->returns->map(fn (BuyerReturn $r) => [
                        'id' => $r->id,
                        'return_date' => $r->return_date->format('Y-m-d'),
                        'quantity' => $r->quantity,
                        'reason' => $r->getAttribute('reason'),
                    ]),
                ],
            ]),
        ]]);
    }

    /**
     * Pack cartons
     *
     * `count` cartons are made, each holding `lines`.
     */
    public function store(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('cartons.create');

        $data = $request->validate([
            'line_id' => ['required', 'integer', 'exists:lines,id'],
            'work_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'hour' => ['required', 'integer', 'between:0,23'],
            'count' => ['required', 'integer', 'between:1,100'],
            // One batch of each colour, by the order's size ratio, instead of typed lines.
            'batches' => ['boolean'],
            'weight_kg' => ['nullable', 'numeric', 'gt:0', 'lt:10000', 'decimal:0,3'],
            'dimensions' => ['nullable', 'string', 'max:60'],
            'lines' => ['exclude_if:batches,true', 'required', 'array', 'min:1', 'max:60'],
            'lines.*.colour_id' => ['required', 'integer', Rule::exists('order_lines', 'colour_id')->where('order_id', $order->id)],
            'lines.*.size_id' => ['required', 'integer', Rule::exists('order_lines', 'size_id')->where('order_id', $order->id)],
            'lines.*.quantity' => ['required', 'integer', 'between:1,10000'],
        ]);

        LineScope::require($request->user(), (int) $data['line_id']);

        /** @var list<array{colour_id: int|string, size_id: int|string, quantity: int|string}> $contents */
        $contents = $data['lines'] ?? [];

        // One row per colour and size.
        $data['lines'] = collect($contents)->groupBy(fn (array $l) => "{$l['colour_id']}:{$l['size_id']}")
            ->map(fn ($rows) => ['colour_id' => (int) $rows[0]['colour_id'], 'size_id' => (int) $rows[0]['size_id'], 'quantity' => (int) $rows->sum('quantity')])
            ->values()->all();

        $this->packing->pack($order->id, $data, $request->user()->id);

        return $this->show($request, $order->refresh())->setStatusCode(201);
    }

    /** Remove a wrong carton that is on no list */
    public function destroy(Request $request, Carton $carton): Response
    {
        Gate::authorize('cartons.delete');
        LineScope::require($request->user(), $carton->line_id);
        $this->packing->unpack($carton);

        return response()->noContent();
    }

    /** Mark the order packed */
    public function close(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('cartons.update');
        $this->packing->close($order);

        return $this->show($request, $order->refresh());
    }

    /** Take a packed order back into production */
    public function reopen(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('cartons.update');
        $this->packing->reopen($order);

        return $this->show($request, $order->refresh());
    }

    /**
     * Make a packing list
     *
     * Takes the unlisted cartons, all of them or those numbered `from` to `to`.
     */
    public function storeList(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('cartons.update');

        $data = $request->validate([
            'from' => ['nullable', 'integer', 'min:1'],
            'to' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $list = $this->packing->makeList($order, isset($data['from']) ? (int) $data['from'] : null, isset($data['to']) ? (int) $data['to'] : null, $data['notes'] ?? null);

        return response()->json(['data' => ['id' => $list->id]], 201);
    }

    /** A packing list with its cartons and delivery, as printed */
    public function document(PackingList $list): JsonResponse
    {
        Gate::authorize('cartons.view');

        $order = $list->order->load(['buyer', 'style']);
        $cartons = $list->cartons()->with(['lines.colour', 'lines.size'])->orderBy('number')->get();
        $delivery = $list->delivery()->first();

        return response()->json(['data' => [
            'number' => "{$order->number}/PL{$list->number}",
            'order_id' => $order->id,
            'order_number' => $order->number,
            'buyer_po' => $order->getAttribute('buyer_po'),
            'buyer_name' => $order->buyer->getAttribute('name'),
            'style_code' => $order->style->code,
            'notes' => $list->getAttribute('notes'),
            'pieces' => (int) $cartons->sum('pieces'),
            'cartons' => $cartons->map(fn (Carton $c) => $this->carton($c)),
            'delivery' => $delivery === null ? null : [
                'number' => "{$order->number}/DN{$list->number}",
                'delivery_date' => $delivery->delivery_date->format('Y-m-d'),
                'destination' => $delivery->getAttribute('destination'),
                'vehicle' => $delivery->getAttribute('vehicle'),
                'driver' => $delivery->getAttribute('driver'),
                'notes' => $delivery->getAttribute('notes'),
            ],
        ]]);
    }

    /** Delete a packing list that has not left */
    public function destroyList(PackingList $list): Response
    {
        Gate::authorize('cartons.delete');
        $this->packing->deleteList($list);

        return response()->noContent();
    }

    /** @return array{id: int, number: int, pieces: int, follows_rule: bool, contents: string, weight_kg: mixed, dimensions: mixed, rows: list<array{colour: string, sizes: array<string, int>, pieces: int}>} */
    private function carton(Carton $carton): array
    {
        return [
            'id' => $carton->id,
            'number' => $carton->number,
            'pieces' => $carton->pieces,
            'follows_rule' => $carton->follows_rule,
            'weight_kg' => $carton->getAttribute('weight_kg'),
            'dimensions' => $carton->getAttribute('dimensions'),
            // Colour by colour with the pieces of each size, for the packing list.
            'rows' => array_values($carton->lines->sortBy(['colour.name', 'size.sort_order'])->groupBy('colour_id')
                ->map(fn ($rows) => [
                    'colour' => (string) $rows->first()->colour->getAttribute('name'),
                    'sizes' => $rows->mapWithKeys(fn (CartonLine $l) => [(string) $l->size->getAttribute('code') => (int) $l->quantity])->all(),
                    'pieces' => (int) $rows->sum('quantity'),
                ])->all()),
            'contents' => $carton->lines->sortBy(['colour.name', 'size.sort_order'])
                ->map(fn (CartonLine $l) => "{$l->colour->getAttribute('name')} {$l->size->getAttribute('code')} x {$l->quantity}")->implode(', '),
        ];
    }
}
