<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BuyerReturn;
use App\Models\DeliveryOut;
use App\Models\Inspection;
use App\Models\PackingList;
use App\Services\Packing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeliveryController extends Controller
{
    public function __construct(private readonly Packing $packing) {}

    /**
     * Dispatch a packing list
     *
     * Refused while the order has a final inspection that is pending or failed.
     */
    public function store(Request $request, PackingList $list): JsonResponse
    {
        Gate::authorize('deliveries.create');

        $data = $request->validate([
            'delivery_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'destination' => ['required', 'string', 'max:200'],
            'vehicle' => ['nullable', 'string', 'max:60'],
            'driver' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $delivery = $this->packing->onShipping($list->order_id, function () use ($list, $data): DeliveryOut {
            if ($list->delivery()->exists()) {
                $this->refuse('list', 'This list has already left.');
            }

            if (Inspection::query()->where('order_id', $list->order_id)->where('status', '!=', 'passed')->exists()) {
                $this->refuse('list', 'A final inspection of this order is pending or failed.');
            }

            return DeliveryOut::query()->create([...$data, 'packing_list_id' => $list->id]);
        });

        return response()->json(['data' => ['id' => $delivery->id]], 201);
    }

    /** Remove a delivery entered by mistake */
    public function destroy(DeliveryOut $delivery): Response
    {
        Gate::authorize('deliveries.delete');

        $this->packing->onShipping($delivery->packingList->order_id, function () use ($delivery): void {
            if ($delivery->returns()->exists()) {
                $this->refuse('delivery', 'The buyer has returned goods from this delivery.');
            }

            $delivery->delete();
        });

        return response()->noContent();
    }

    /** Record pieces the buyer sent back */
    public function storeReturn(Request $request, DeliveryOut $delivery): JsonResponse
    {
        Gate::authorize('deliveries.update');

        $data = $request->validate([
            'return_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        // Allowed on a closed order too: returns can arrive late.
        $left = (int) $delivery->packingList->cartons()->sum('pieces') - (int) $delivery->returns()->sum('quantity');

        if ($data['quantity'] > $left) {
            $this->refuse('quantity', "Only {$left} pieces of this delivery are still with the buyer.");
        }

        return response()->json(['data' => ['id' => $delivery->returns()->create($data)->id]], 201);
    }

    /** Remove a wrong return */
    public function destroyReturn(BuyerReturn $return): Response
    {
        Gate::authorize('deliveries.delete');
        $return->delete();

        return response()->noContent();
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
