<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStage;
use App\Models\OutsourcedJob;
use App\Models\StageCount;
use App\Services\FloorTracking;
use App\Services\LineLoading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderStageController extends Controller
{
    public function __construct(private readonly LineLoading $loading, private readonly FloorTracking $floor) {}

    /** The order's own process stages, with standard times and what is loaded on lines */
    public function index(Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $loaded = $order->allocations()->groupBy('stage_key')->selectRaw('stage_key, sum(quantity) as total')->pluck('total', 'stage_key');

        return response()->json(['data' => $order->stages()->orderBy('sort')->get()->map(fn (OrderStage $s) => [
            ...$s->only(['id', 'key', 'label', 'type', 'after', 'rework_to', 'optional', 'outsourceable', 'enabled', 'outsourced']),
            'smv' => $this->loading->smv($order, $s->key),
            'loaded' => (int) ($loaded[$s->key] ?? 0),
        ])]);
    }

    /** Switch an optional stage off, or send a stage outside */
    public function update(Request $request, Order $order, OrderStage $stage): JsonResponse
    {
        Gate::authorize('order_plans.update');
        abort_unless($stage->order_id === $order->id, 404);

        $data = $request->validate(['enabled' => ['sometimes', 'boolean'], 'outsourced' => ['sometimes', 'boolean']]);

        if (! in_array($order->status, ['planned', 'in_production'], true)) {
            throw ValidationException::withMessages(['stage' => 'Stages change only while the order is planned or in production.']);
        }

        if (($data['enabled'] ?? true) === false && ! $stage->optional) {
            throw ValidationException::withMessages(['enabled' => 'This stage cannot be switched off.']);
        }

        if (($data['outsourced'] ?? false) && ! $stage->outsourceable) {
            throw ValidationException::withMessages(['outsourced' => 'This stage is not one that goes outside.']);
        }

        $stage->fill($data);

        if ($stage->isDirty() && ($order->allocations()->where('stage_key', $stage->key)->exists() || ($stage->type === 'cutting' && $order->lays()->exists()))) {
            throw ValidationException::withMessages(['stage' => 'Remove the line loading or lays of this stage first.']);
        }

        if ($stage->isDirty() && (StageCount::query()->where('order_id', $order->id)->where('stage_key', $stage->key)->exists()
            || OutsourcedJob::query()->where('order_id', $order->id)->where('stage_key', $stage->key)->exists())) {
            throw ValidationException::withMessages(['stage' => 'Work is already recorded for this stage.']);
        }

        DB::transaction(function () use ($order, $stage): void {
            $stage->save();
            $this->floor->check($order);
        });

        return $this->index($order);
    }
}
