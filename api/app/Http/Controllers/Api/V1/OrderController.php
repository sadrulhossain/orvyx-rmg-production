<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveApprovalRequest;
use App\Http\Requests\Api\V1\SaveBomRequest;
use App\Http\Requests\Api\V1\SaveOrderLinesRequest;
use App\Http\Requests\Api\V1\SaveOrderSplitRequest;
use App\Http\Requests\Api\V1\SavePackingRuleRequest;
use App\Http\Requests\Api\V1\StoreOrderRequest;
use App\Http\Requests\Api\V1\UpdateOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Models\PackingRule;
use App\Models\Style;
use App\Services\DocumentStore;
use App\Support\ListQuery;
use App\Support\OrderSplit;
use App\Support\SyncLines;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    use SavesBom;

    private const DETAIL = ['buyer', 'style', 'lines', 'bomLines.material.unit', 'certifications', 'packingRule', 'documents'];

    /** List orders */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Order::class);
        $request->validate(['status' => ['nullable', Rule::in(array_keys(config('statuses.order.states')))]]);

        return OrderResource::collection(ListQuery::get(
            Order::query()->with(['buyer', 'style'])->withSum('lines', 'quantity')
                ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status)),
            $request,
            search: ['number', 'buyer_po'],
            sortable: ['number', 'order_date', 'delivery_date'],
            filters: ['buyer_id' => 'integer', 'style_id' => 'integer'],
            default: 'delivery_date',
        ));
    }

    /** Show an order with its breakdown, bill of materials and files */
    public function show(Order $order): OrderResource
    {
        Gate::authorize('view', $order);

        return $this->detail($order);
    }

    /**
     * Create an order
     *
     * Takes the style's buyer and a copy of its bill of materials.
     */
    public function store(StoreOrderRequest $request): OrderResource
    {
        $data = $request->validated();

        $order = DB::transaction(function () use ($data): Order {
            $style = Style::query()->findOrFail($data['style_id']);
            $order = Order::query()->create([...collect($data)->except('certification_codes')->all(), 'buyer_id' => $style->buyer_id]);

            $this->copyStyleBom($order);
            $this->syncCertifications($order, $data['certification_codes'] ?? []);

            return $order;
        });

        return $this->detail($order);
    }

    /** Update the order's details and certification needs */
    public function update(UpdateOrderRequest $request, Order $order): OrderResource
    {
        $data = $request->validated();
        $order->update(collect($data)->except('certification_codes')->all());

        if (array_key_exists('certification_codes', $data) && $order->isEditable()) {
            $this->syncCertifications($order, $data['certification_codes']);
        }

        return $this->detail($order);
    }

    /** Replace the colour and size breakdown */
    public function lines(SaveOrderLinesRequest $request, Order $order): OrderResource
    {
        $this->requireEditable($order);
        $lines = $request->validated('lines');

        if ($lines === [] && $order->status !== 'draft') {
            throw ValidationException::withMessages(['lines' => 'A confirmed order needs at least one quantity.']);
        }

        SyncLines::sync($order->lines(), $lines, ['colour_id', 'size_id']);

        return $this->detail($order);
    }

    /**
     * Split the quantity across colours and the batch size ratio
     *
     * Replaces the colour and size breakdown: equal shares by colour unless each colour has a quantity.
     */
    public function split(SaveOrderSplitRequest $request, Order $order): OrderResource
    {
        $this->requireEditable($order);
        $data = $request->validated();
        $ratio = [];
        $perColour = [];

        foreach ($data['size_ratio'] as $r) {
            $ratio[(int) $r['size_id']] = (int) $r['pieces'];
        }

        foreach ($data['colours'] as $c) {
            if (isset($c['quantity'])) {
                $perColour[(int) $c['colour_id']] = (int) $c['quantity'];
            }
        }

        $colours = array_column($data['colours'], 'colour_id');

        DB::transaction(function () use ($order, $data, $ratio, $colours, $perColour): void {
            SyncLines::sync($order->lines(), OrderSplit::lines($data['quantity'], $colours, $ratio, $perColour), ['colour_id', 'size_id']);
            $order->update(['size_ratio' => $ratio]);
        });

        return $this->detail($order);
    }

    /** Replace the order's bill of materials */
    public function bom(SaveBomRequest $request, Order $order): OrderResource
    {
        $this->requireEditable($order);

        if ($request->validated('lines') === [] && $order->status !== 'draft') {
            throw ValidationException::withMessages(['lines' => 'A confirmed order needs a bill of materials.']);
        }

        $this->syncBom($order, $request->validated('lines'));

        return $this->detail($order);
    }

    /** Replace the order's bill of materials with the style's current one */
    public function copyBom(Order $order): OrderResource
    {
        Gate::authorize('update', $order);
        $this->requireEditable($order);

        if ($order->style->bomLines()->doesntExist()) {
            throw ValidationException::withMessages(['order' => 'The style has no bill of materials yet.']);
        }

        $this->copyStyleBom($order);

        return $this->detail($order);
    }

    /** Set how the order is packed into cartons */
    public function packing(SavePackingRuleRequest $request, Order $order): OrderResource
    {
        if (! $order->isOpen() || in_array($order->status, ['packed', 'delivered'], true)) {
            throw ValidationException::withMessages(['order' => 'The order is already packed.']);
        }

        $data = $request->validated();
        $rule = PackingRule::query()->firstOrNew(['order_id' => $order->id]);
        $rule->fill([...$data, 'size_ratio' => $data['size_ratio'] ?? null])->save();

        return $this->detail($order);
    }

    /**
     * Move the order to another status
     *
     * Follows config/statuses.php. `planned` is set by saving the order plan, `packed` on the packing screen and
     * `delivered` by the deliveries; closing needs `orders.close`.
     */
    public function status(Request $request, Order $order): OrderResource
    {
        $request->validate(['status' => ['required', Rule::in(array_keys(config('statuses.order.states')))]]);
        $to = $request->string('status')->value();

        Gate::authorize($to === 'closed' ? 'close' : 'update', $order);

        DB::transaction(function () use ($order, $to): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $elsewhere = in_array($to, ['planned', 'packed', 'delivered'], true) || ($to === 'in_production' && $locked->status === 'packed');

            if ($elsewhere || ! in_array($to, config("statuses.order.states.{$locked->status}.next"), true)) {
                throw ValidationException::withMessages(['status' => "An order cannot go from {$locked->status} to {$to} here."]);
            }

            if ($to === 'confirmed' && ($locked->lines()->doesntExist() || $locked->bomLines()->doesntExist())) {
                throw ValidationException::withMessages(['status' => 'Enter the quantities and the bill of materials before confirming.']);
            }

            if ($to === 'cancelled' && $locked->packingLists()->whereHas('delivery')->exists()) {
                throw ValidationException::withMessages(['status' => 'Goods of this order have left the factory, so it cannot be cancelled.']);
            }

            $locked->update(['status' => $to]);
        });

        return $this->detail($order->refresh());
    }

    /** Record the buyer's approval; cutting cannot start without it */
    public function approve(SaveApprovalRequest $request, Order $order): OrderResource
    {
        $this->requireOpen($order);
        $order->update($request->validated());

        return $this->detail($order);
    }

    /** Take back an approval entered by mistake, while nothing is cut */
    public function unapprove(Order $order): OrderResource
    {
        Gate::authorize('update', $order);
        $this->requireOpen($order);

        if ($order->lays()->where('status', 'cut')->exists()) {
            throw ValidationException::withMessages(['order' => 'Fabric of this order is already cut.']);
        }

        $order->update(['approval_date' => null, 'approval_reference' => null, 'approved_by' => null]);

        return $this->detail($order);
    }

    /** Delete a draft order */
    public function destroy(Order $order, DocumentStore $documents): Response
    {
        Gate::authorize('delete', $order);

        if ($order->status !== 'draft') {
            throw ValidationException::withMessages(['order' => 'Only a draft order can be deleted. Cancel it instead.']);
        }

        $documents->deleteAll($order->documents()->get());
        $order->delete();

        return response()->noContent();
    }

    private function detail(Order $order): OrderResource
    {
        return new OrderResource($order->load(self::DETAIL)->loadSum('lines', 'quantity'));
    }

    private function requireOpen(Order $order): void
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['order' => 'A closed or cancelled order cannot be changed.']);
        }
    }

    private function requireEditable(Order $order): void
    {
        if (! $order->isEditable()) {
            throw ValidationException::withMessages(['order' => 'Remove the order plan first: quantities and materials are fixed once planned.']);
        }
    }

    /** @param  list<string>  $codes */
    private function syncCertifications(Order $order, array $codes): void
    {
        SyncLines::sync($order->certifications(), array_map(fn (string $c) => ['certification_code' => $c], $codes), ['certification_code']);
    }
}
