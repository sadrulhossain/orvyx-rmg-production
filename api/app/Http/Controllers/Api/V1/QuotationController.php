<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ConfirmQuotationRequest;
use App\Http\Requests\Api\V1\SaveQuotationSheetRequest;
use App\Http\Requests\Api\V1\StoreQuotationRequest;
use App\Http\Requests\Api\V1\UpdateQuotationRequest;
use App\Http\Resources\Api\V1\QuotationResource;
use App\Models\Order;
use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Models\Style;
use App\Services\Costing;
use App\Support\ListQuery;
use App\Support\Money;
use App\Support\Settings;
use App\Support\SyncLines;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuotationController extends Controller
{
    use SavesBom;

    public function __construct(private readonly Costing $costing) {}

    /** List quotations */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Quotation::class);
        $request->validate(['status' => ['nullable', Rule::in(array_keys(config('statuses.quotation.states')))]]);

        return QuotationResource::collection(ListQuery::get(
            Quotation::query()->with(['buyer', 'style', 'order'])
                ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status)),
            $request,
            search: ['number'],
            sortable: ['number', 'created_at'],
            filters: ['buyer_id' => 'integer', 'style_id' => 'integer'],
            default: '-created_at',
        ));
    }

    /** Show a quotation with its cost sheet */
    public function show(Quotation $quotation): QuotationResource
    {
        Gate::authorize('view', $quotation);

        return $this->detail($quotation);
    }

    /**
     * Create a quotation
     *
     * Takes the style's buyer and bill of materials (without prices) and the saved cost heads.
     */
    public function store(StoreQuotationRequest $request): QuotationResource
    {
        $data = $request->validated();

        $quotation = DB::transaction(function () use ($data): Quotation {
            $style = Style::query()->findOrFail($data['style_id']);
            $quotation = Quotation::query()->create([
                'total_lines' => (int) Settings::get('floor_lines') ?: null,
                'machines_per_line' => (int) Settings::get('machines_per_line') ?: null,
                ...$this->rated($data),
                'buyer_id' => $style->buyer_id,
            ]);

            $this->costing->save(
                $quotation,
                $this->costing->goodsFromStyle($quotation),
                array_map(fn (string $d) => ['description' => $d, 'amount' => '0'], config('quotations.lump_sums')),
                $this->costing->defaultCosts($quotation),
            );

            return $quotation;
        });

        return $this->detail($quotation);
    }

    /** Change the quantity, days, rate and other inputs of a draft quotation */
    public function update(UpdateQuotationRequest $request, Quotation $quotation): QuotationResource
    {
        $this->requireDraft($quotation);
        $data = $this->rated($request->validated() + ['currency' => $quotation->currency]);

        // Quantities typed per colour no longer add up to a new total: back to equal shares.
        if (isset($data['order_quantity']) && (int) $data['order_quantity'] !== $quotation->order_quantity) {
            $data['colours'] = array_map(fn (array $c) => ['colour_id' => $c['colour_id'], 'quantity' => null], $quotation->colours ?? []);
        }

        $quotation->update($data);

        return $this->detail($quotation);
    }

    /** Save the cost sheet, profit and breakdown */
    public function sheet(SaveQuotationSheetRequest $request, Quotation $quotation): QuotationResource
    {
        $this->requireDraft($quotation);
        $data = $request->validated();
        $ratio = [];

        foreach ($data['size_ratio'] as $r) {
            $ratio[(int) $r['size_id']] = (int) $r['pieces'];
        }

        DB::transaction(function () use ($quotation, $data, $ratio): void {
            $this->costing->save($quotation, $data['goods'], $data['lumps'], $data['costs']);
            $quotation->update([
                'profit_amount' => isset($data['profit_amount']) ? Money::toStored((string) $data['profit_amount']) : null,
                'profit_percent' => $data['profit_percent'] ?? null,
                'colours' => array_map(fn (array $c) => ['colour_id' => (int) $c['colour_id'], 'quantity' => isset($c['quantity']) ? (int) $c['quantity'] : null], $data['colours']),
                'size_ratio' => $ratio,
            ]);
        });

        return $this->detail($quotation);
    }

    /** Replace the goods lines with the style's bill of materials, keeping the prices already typed */
    public function copyBom(Quotation $quotation): QuotationResource
    {
        Gate::authorize('update', $quotation);
        $this->requireDraft($quotation);

        DB::transaction(function () use ($quotation): void {
            $lines = $quotation->lines()->orderBy('position')->get();
            $prices = $lines->where('kind', 'goods')->whereNotNull('material_id')->pluck('unit_price', 'material_id');
            $goods = array_map(
                fn (array $g) => [...$g, 'unit_price' => Money::toAmount((int) ($prices[$g['material_id']] ?? 0))],
                $this->costing->goodsFromStyle($quotation),
            );

            $this->costing->save(
                $quotation,
                $goods,
                $lines->where('kind', 'lump')->map(fn (QuotationLine $l) => ['description' => $l->description, 'amount' => Money::toAmount($l->amount)])->values()->all(),
                $lines->where('kind', 'cost')->mapWithKeys(fn (QuotationLine $l) => [(string) $l->cost_key => Money::toAmount($l->amount)])->all(),
            );
        });

        return $this->detail($quotation);
    }

    /** Keep this quotation's cost heads as the defaults of new quotations */
    public function saveCostDefaults(Quotation $quotation): Response
    {
        Gate::authorize('update', $quotation);
        $this->costing->saveDefaultCosts($quotation);

        return response()->noContent();
    }

    /**
     * Confirm the quotation and make it an order
     *
     * The price per piece and the production days are fixed on the order.
     */
    public function confirm(ConfirmQuotationRequest $request, Quotation $quotation): QuotationResource
    {
        $data = $request->validated();

        DB::transaction(function () use ($quotation, $data): void {
            $locked = Quotation::query()->lockForUpdate()->findOrFail($quotation->id);
            $this->requireDraft($locked);
            $breakdown = $this->costing->breakdown($locked);
            $totals = $this->costing->totals($locked);

            if ($breakdown === []) {
                throw ValidationException::withMessages(['colours' => 'Enter the colours and the size ratio before confirming.']);
            }

            if ($totals['goods'] === 0) {
                throw ValidationException::withMessages(['quotation' => 'Price the goods before confirming.']);
            }

            if ($locked->style->bomLines()->doesntExist()) {
                throw ValidationException::withMessages(['quotation' => 'The style has no bill of materials yet.']);
            }

            $order = Order::query()->create([
                ...$data,
                'buyer_id' => $locked->buyer_id,
                'style_id' => $locked->style_id,
                'status' => 'confirmed',
                'currency' => $locked->currency,
                'exchange_rate' => $locked->exchange_rate,
                'size_ratio' => $locked->size_ratio,
                'unit_price' => $totals['quoted_unit_price'],
                'production_days' => $locked->production_days,
                'notes' => $locked->notes,
            ]);
            SyncLines::sync($order->lines(), $breakdown, ['colour_id', 'size_id']);
            $this->copyStyleBom($order);

            $locked->update([
                'status' => 'confirmed',
                'batch_price' => $totals['batch_price'],
                'unit_price' => $totals['quoted_unit_price'],
                'order_id' => $order->id,
            ]);
        });

        return $this->detail($quotation->refresh());
    }

    /** Delete a draft quotation */
    public function destroy(Quotation $quotation): Response
    {
        Gate::authorize('delete', $quotation);
        $this->requireDraft($quotation);
        $quotation->delete();

        return response()->noContent();
    }

    private function detail(Quotation $quotation): QuotationResource
    {
        return new QuotationResource($quotation->load(['buyer', 'style', 'order', 'lines']));
    }

    private function requireDraft(Quotation $quotation): void
    {
        if (! $quotation->isDraft()) {
            throw ValidationException::withMessages(['quotation' => 'A confirmed quotation cannot be changed.']);
        }
    }

    /**
     * The taka is the base currency, so its rate is always 1.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function rated(array $data): array
    {
        return ($data['currency'] ?? 'USD') === 'BDT' ? [...$data, 'exchange_rate' => '1'] : $data;
    }
}
