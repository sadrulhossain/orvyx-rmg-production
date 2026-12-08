<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class InspectionController extends Controller
{
    /** The latest final inspections */
    public function index(): JsonResponse
    {
        Gate::authorize('inspections.view');

        return response()->json(['data' => Inspection::query()->with('order')->orderByDesc('id')->limit(200)->get()->map(fn (Inspection $i) => [
            'id' => $i->id,
            'order_number' => $i->order->number,
            'inspection_date' => $i->inspection_date->format('Y-m-d'),
            'lot_quantity' => $i->lot_quantity,
            'sample_size' => $i->sample_size,
            'accept_limit' => $i->accept_limit,
            'defective' => $i->defective,
            'status' => $i->status,
            'status_label' => config("statuses.inspection.states.{$i->status}.label"),
            'notes' => $i->notes,
        ])]);
    }

    /** Open a final inspection of a lot */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('inspections.create');

        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'inspection_date' => ['required', 'date_format:Y-m-d'],
            'lot_quantity' => ['required', 'integer', 'between:1,10000000'],
            'sample_size' => ['required', 'integer', 'min:1', 'lte:lot_quantity'],
            'accept_limit' => ['required', 'integer', 'min:0', 'lt:sample_size'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (! in_array(Order::query()->findOrFail($data['order_id'])->status, ['in_production', 'packed'], true)) {
            throw ValidationException::withMessages(['order_id' => 'Only an order in production or packed can be inspected.']);
        }

        return response()->json(['data' => ['id' => Inspection::query()->create([...$data, 'user_id' => $request->user()->id])->id]], 201);
    }

    /** Record the defective pieces found: within the limit passes, above it fails */
    public function result(Request $request, Inspection $inspection): JsonResponse
    {
        Gate::authorize('inspections.update');
        $data = $request->validate(['defective' => ['required', 'integer', 'min:0', "max:{$inspection->sample_size}"]]);

        $status = (int) $data['defective'] <= $inspection->accept_limit ? 'passed' : 'failed';
        $this->move($inspection, $status, ['defective' => $data['defective'], 'user_id' => $request->user()->id]);

        return response()->json(['data' => ['id' => $inspection->id, 'status' => $status]]);
    }

    /** Inspect a failed lot again */
    public function reopen(Inspection $inspection): JsonResponse
    {
        Gate::authorize('inspections.update');
        $this->move($inspection, 'pending', ['defective' => null]);

        return response()->json(['data' => ['id' => $inspection->id, 'status' => 'pending']]);
    }

    /** Delete an inspection that has no result */
    public function destroy(Inspection $inspection): Response
    {
        Gate::authorize('inspections.delete');

        if ($inspection->status !== 'pending') {
            throw ValidationException::withMessages(['inspection' => 'An inspection with a result is kept.']);
        }

        $inspection->delete();

        return response()->noContent();
    }

    /** @param  array<string, mixed>  $values */
    private function move(Inspection $inspection, string $status, array $values): void
    {
        if (! in_array($status, config("statuses.inspection.states.{$inspection->status}.next"), true)) {
            throw ValidationException::withMessages(['inspection' => 'The inspection is not in a state that allows this.']);
        }

        $inspection->update([...$values, 'status' => $status]);
    }
}
