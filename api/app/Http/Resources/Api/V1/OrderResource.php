<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'buyer_id' => $this->buyer_id,
            'buyer_name' => $this->buyer->name,
            'style_id' => $this->style_id,
            'style_code' => $this->style->code,
            'buyer_po' => $this->buyer_po,
            'order_date' => $this->order_date->format('Y-m-d'),
            'delivery_date' => $this->delivery_date->format('Y-m-d'),
            'currency' => $this->currency,
            'exchange_rate' => $this->exchange_rate,
            // Agreed on the quotation and fixed: no request changes them. The price only for those who see quotations.
            'unit_price' => $this->unit_price !== null && $request->user()?->can('quotations.view') ? Money::toAmount($this->unit_price) : null,
            'production_days' => $this->production_days,
            'size_ratio' => $this->size_ratio ?? [],
            'is_abnormal' => $this->is_abnormal,
            'approval_date' => $this->approval_date?->format('Y-m-d'),
            'approval_reference' => $this->approval_reference,
            'approved_by' => $this->approved_by,
            'status' => $this->status,
            'status_label' => config("statuses.order.states.{$this->status}.label", $this->status),
            'notes' => $this->notes,
            'quantity' => (int) ($this->lines_sum_quantity ?? 0),
            'editable' => $this->isEditable(),
            'certification_codes' => $this->whenLoaded('certifications', fn () => $this->certifications->pluck('certification_code')->values()),
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn ($l) => ['colour_id' => $l->colour_id, 'size_id' => $l->size_id, 'quantity' => $l->quantity])->values()),
            'bom_lines' => BomLineResource::collection($this->whenLoaded('bomLines')),
            'packing_rule' => $this->whenLoaded('packingRule', fn () => $this->packingRule === null ? null : [
                'method' => $this->packingRule->method,
                'pieces_per_carton' => $this->packingRule->pieces_per_carton,
                'size_ratio' => $this->packingRule->size_ratio ?? [],
                'instructions' => $this->packingRule->instructions,
            ]),
            'documents' => DocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
