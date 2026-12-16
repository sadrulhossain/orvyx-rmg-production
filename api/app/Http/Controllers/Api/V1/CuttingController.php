<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveLayRequest;
use App\Models\Bundle;
use App\Models\Lay;
use App\Models\LayRoll;
use App\Models\Line;
use App\Models\Order;
use App\Services\Cutting;
use App\Support\LineScope;
use App\Support\SyncLines;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CuttingController extends Controller
{
    public function __construct(private readonly Cutting $cutting) {}

    /** Orders to cut: planned or in production, the earliest cutting date first */
    public function orders(): JsonResponse
    {
        Gate::authorize('cutting.view');

        return response()->json(['data' => DB::select(<<<'SQL'
            select o.id, o.number, o.status, s.code as style_code, p.cutting_start, o.delivery_date,
                   coalesce((select sum(quantity) from order_lines where order_id = o.id), 0)::int as ordered,
                   coalesce((select sum(quantity) from bundles where order_id = o.id), 0)::int as cut
            from orders o
            join styles s on s.id = o.style_id
            join order_plans p on p.order_id = o.id
            where o.status in ('planned', 'in_production')
              and exists (select 1 from order_stages t where t.order_id = o.id and t.type = 'cutting' and t.enabled)
            order by p.cutting_start, o.number
            SQL)]);
    }

    /** An order's lays, pieces cut against ordered, and fabric used against allowed */
    public function show(Order $order): JsonResponse
    {
        Gate::authorize('cutting.view');

        $lays = $order->lays()->with(['rolls', 'material.unit', 'colour', 'line'])->withSum('bundles', 'quantity')->withCount('bundles')->orderBy('number')->get();

        return response()->json(['data' => [
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'style_code' => $order->style->code,
                'approval' => $order->approval_date === null ? null : [
                    'date' => $order->approval_date->format('Y-m-d'), 'reference' => $order->approval_reference, 'by' => $order->approved_by,
                ],
            ],
            // What the lay form chooses from, so cutting staff need no master data screens.
            'materials' => $order->bomLines()->with('material.unit')->get()->unique('material_id')->values()
                ->map(fn ($l) => ['id' => $l->material_id, 'code' => $l->material->code, 'name' => $l->material->name, 'unit_code' => $l->material->unit->code]),
            'colours' => $order->lines()->with('colour')->get()->unique('colour_id')->values()->map(fn ($l) => ['id' => $l->colour_id, 'name' => $l->colour->name]),
            'sizes' => $order->lines()->with('size')->get()->unique('size_id')->sortBy('size.sort_order')->values()->map(fn ($l) => ['id' => $l->size_id, 'code' => $l->size->code]),
            'tables' => Line::query()->where('is_active', true)->whereRelation('section', 'stage_type', 'cutting')->orderBy('code')->get(['id', 'code', 'name']),
            'lays' => $lays->map(fn (Lay $lay) => [
                'id' => $lay->id,
                'number' => $lay->number,
                'status' => $lay->status,
                'line_id' => $lay->line_id,
                'line_code' => $lay->line?->code,
                'material_id' => $lay->material_id,
                'material_code' => $lay->material->code,
                'unit_code' => $lay->material->unit->code,
                'colour_id' => $lay->colour_id,
                'colour_name' => $lay->colour->name,
                'ratio' => $lay->ratio,
                'marker_length' => $lay->marker_length,
                'marker_efficiency' => $lay->marker_efficiency,
                'fabric_cut' => $lay->fabric_cut,
                'lay_date' => $lay->lay_date->format('Y-m-d'),
                'notes' => $lay->notes,
                'rolls' => $lay->rolls->map(fn (LayRoll $r) => $r->only(['roll_number', 'shade_lot', 'plies', 'fabric_used'])),
                'plies' => (int) $lay->rolls->sum('plies'),
                'pieces' => (int) $lay->rolls->sum('plies') * array_sum(array_column($lay->ratio, 'pieces')),
                'bundles' => (int) $lay->getAttribute('bundles_count'),
            ]),
            'counts' => $this->cutting->counts($order),
            'fabric' => $this->cutting->fabric($order),
        ]]);
    }

    /** Plan a lay */
    public function store(SaveLayRequest $request, Order $order): JsonResponse
    {
        $this->cutting->requireCuttable($order);
        $this->cutting->requireApproval($order);
        LineScope::requireTable($request->user(), (int) $request->validated('line_id'));

        DB::transaction(function () use ($request, $order): void {
            Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->write($order->lays()->make(['number' => (int) $order->lays()->max('number') + 1]), [...$request->validated(), 'fabric_cut' => $request->fabricCut()]);
        });

        return $this->show($order)->setStatusCode(201);
    }

    /** Change a lay that is not cut yet */
    public function update(SaveLayRequest $request, Lay $lay): JsonResponse
    {
        $this->requireDraft($lay);
        $this->cutting->requireCuttable($lay->order);
        $this->cutting->requireApproval($lay->order);
        LineScope::requireTable($request->user(), $lay->line_id);
        LineScope::requireTable($request->user(), (int) $request->validated('line_id'));
        DB::transaction(fn () => $this->write($lay, [...$request->validated(), 'fabric_cut' => $request->fabricCut()]));

        return $this->show($lay->order);
    }

    /** Delete a lay that is not cut */
    public function destroy(Request $request, Lay $lay): Response
    {
        Gate::authorize('cutting.delete');
        LineScope::requireTable($request->user(), $lay->line_id);
        $this->requireDraft($lay);
        $lay->delete();

        return response()->noContent();
    }

    /** Record the lay as cut and make its bundles */
    public function cut(Request $request, Lay $lay): JsonResponse
    {
        Gate::authorize('cutting.update');
        LineScope::requireTable($request->user(), $lay->line_id);
        $this->cutting->cut($lay);

        return $this->show($lay->order->refresh());
    }

    /** Take back a cut entered by mistake */
    public function reopen(Request $request, Lay $lay): JsonResponse
    {
        Gate::authorize('cutting.delete');
        LineScope::requireTable($request->user(), $lay->line_id);
        $this->cutting->reopen($lay);

        return $this->show($lay->order->refresh());
    }

    /**
     * The order's bundles, for tickets and panel replacement
     *
     * `lay_id` narrows to one lay.
     */
    public function bundles(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('cutting.view');
        $request->validate(['lay_id' => ['nullable', 'integer']]);

        $bundles = $order->bundles()->with(['colour', 'size', 'lay'])->withSum('events', 'quantity')
            ->when($request->query('lay_id'), fn ($q, $lay) => $q->where('lay_id', $lay))
            ->orderBy('number')->limit(config('orders.max_batches'))->get();

        return response()->json(['data' => $bundles->map(fn (Bundle $b) => [
            'id' => $b->id,
            'number' => $b->number,
            // What the ticket's QR code carries.
            'code' => "{$order->number}#{$b->number}",
            'lay_number' => $b->lay->number,
            'colour' => $b->colour->name,
            'size' => $b->size->code,
            'shade_lot' => $b->shade_lot,
            'first_piece' => $b->first_piece,
            'last_piece' => $b->lastPiece(),
            'quantity' => $b->quantity,
            'replaced' => (int) $b->getAttribute('events_sum_quantity'),
        ])]);
    }

    /** Record panels cut again for a bundle */
    public function replace(Request $request, Bundle $bundle): JsonResponse
    {
        Gate::authorize('cutting.update');

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'fabric_used' => ['required', 'numeric', 'gt:0', 'lt:1000000000', 'decimal:0,4'],
            'note' => ['required', 'string', 'max:255'],
            // Which pieces were found defective.
            'piece_numbers' => ['nullable', 'array', 'max:10000'],
            'piece_numbers.*' => ['integer', 'min:1'],
        ]);

        if (! $bundle->order->isOpen()) {
            throw ValidationException::withMessages(['bundle' => 'The order is closed or cancelled.']);
        }

        $data['piece_numbers'] = Cutting::pieceNumbers($bundle, $data['piece_numbers'] ?? null, (int) $data['quantity']);
        $bundle->events()->create([...$data, 'type' => 'panel_replacement']);

        return response()->json(['data' => ['bundle_id' => $bundle->id]], 201);
    }

    /** @param  array<string, mixed>  $data */
    private function write(Lay $lay, array $data): void
    {
        $ratio = array_map(fn (array $r) => ['size_id' => (int) $r['size_id'], 'pieces' => (int) $r['pieces']], $data['ratio']);
        $lay->fill([...collect($data)->except(['rolls', 'ratio'])->all(), 'ratio' => $ratio])->save();

        SyncLines::sync($lay->rolls(), array_values($data['rolls']), ['roll_number']);
    }

    private function requireDraft(Lay $lay): void
    {
        if ($lay->status !== 'draft') {
            throw ValidationException::withMessages(['lay' => 'A cut lay cannot be changed. Reopen it first.']);
        }
    }
}
