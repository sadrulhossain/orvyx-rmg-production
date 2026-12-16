<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Colour;
use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Models\Size;
use App\Services\Costing;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Quotation */
class QuotationResource extends JsonResource
{
    /** @return array<int|string, mixed> */
    public function toArray(Request $request): array
    {
        $costing = app(Costing::class);
        $totals = $costing->totals($this->resource);

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'status_label' => config("statuses.quotation.states.{$this->status}.label", $this->status),
            'style_id' => $this->style_id,
            'style_code' => $this->style->code,
            'style_name' => $this->style->name,
            'buyer_id' => $this->buyer_id,
            'buyer_name' => $this->buyer->name,
            'order_id' => $this->order_id,
            'order_number' => $this->order?->number,
            'currency' => $this->currency,
            'exchange_rate' => $this->exchange_rate,
            'order_quantity' => $this->order_quantity,
            'production_days' => $this->production_days,
            'total_lines' => $this->total_lines,
            'lines_required' => $this->lines_required,
            'machines_per_line' => $this->machines_per_line,
            'normal_rate' => $this->normal_rate,
            'profit_amount' => $this->profit_amount === null ? null : Money::toAmount($this->profit_amount),
            'profit_percent' => $this->profit_percent,
            'notes' => $this->notes,
            'batches' => $costing->batches($this->resource),
            'totals' => array_map(fn (int $stored) => Money::toAmount($stored), $totals),
            'totals_bdt' => array_map(fn (int $stored) => Money::toAmount(Money::convert($stored, $this->exchange_rate, '1')), $totals),
            ...$costing->linesNeeded($this->resource),
            // The sheet and the breakdown are sent with one quotation, not with the list.
            $this->mergeWhen($this->resource->relationLoaded('lines'), fn () => $this->sheet($costing)),
        ];
    }

    /** @return array<string, mixed> */
    private function sheet(Costing $costing): array
    {
        $lines = $this->resource->lines->sortBy('position');
        $of = fn (string $kind) => $lines->where('kind', $kind)->values();
        $breakdown = $costing->breakdown($this->resource);
        $colours = Colour::query()->whereIn('id', array_column($breakdown, 'colour_id'))->pluck('name', 'id');
        $sizes = Size::query()->whereIn('id', array_column($breakdown, 'size_id'))->pluck('code', 'id');
        $saved = $of('cost')->keyBy('cost_key');
        /** @var array<string, string> $heads */
        $heads = config('quotations.cost_heads');
        /** @var array<int, int> $ratio */
        $ratio = $this->resource->size_ratio ?? [];

        return [
            'goods' => $of('goods')->map(fn (QuotationLine $l) => [
                'material_id' => $l->material_id,
                'description' => $l->description,
                'unit_label' => $l->unit_label,
                'quantity' => $l->quantity,
                'unit_price' => Money::toAmount((int) $l->unit_price),
                'amount' => Money::toAmount($l->amount),
            ])->all(),
            'lumps' => $of('lump')->map(fn (QuotationLine $l) => ['description' => $l->description, 'amount' => Money::toAmount($l->amount)])->all(),
            'costs' => collect($heads)->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
                'amount' => Money::toAmount((int) $saved->get($key)?->amount),
            ])->values()->all(),
            'colours' => $this->resource->colours ?? [],
            'size_ratio' => collect($ratio)->map(fn (int $pieces, int $size) => ['size_id' => $size, 'pieces' => $pieces])->values()->all(),
            'breakdown' => array_map(fn (array $b) => [
                'colour' => (string) ($colours[$b['colour_id']] ?? ''),
                'size' => (string) ($sizes[$b['size_id']] ?? ''),
                'quantity' => $b['quantity'],
            ], $breakdown),
        ];
    }
}
