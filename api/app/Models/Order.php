<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $order_date
 * @property Carbon $delivery_date
 * @property Carbon|null $approval_date
 */
#[Fillable(['number', 'buyer_id', 'style_id', 'buyer_po', 'order_date', 'delivery_date', 'currency', 'exchange_rate', 'unit_price', 'production_days', 'size_ratio', 'status', 'notes', 'is_abnormal', 'approval_date', 'approval_reference', 'approved_by'])]
class Order extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'currency' => 'BDT'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['buyer_id' => 'integer', 'style_id' => 'integer', 'order_date' => 'date:Y-m-d', 'delivery_date' => 'date:Y-m-d', 'exchange_rate' => 'decimal:6', 'unit_price' => 'integer', 'production_days' => 'integer', 'size_ratio' => 'array', 'is_abnormal' => 'boolean', 'approval_date' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    /** @return BelongsTo<Style, $this> */
    public function style(): BelongsTo
    {
        return $this->belongsTo(Style::class);
    }

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    /** @return HasMany<OrderBomLine, $this> */
    public function bomLines(): HasMany
    {
        return $this->hasMany(OrderBomLine::class);
    }

    /** @return HasMany<OrderCertification, $this> */
    public function certifications(): HasMany
    {
        return $this->hasMany(OrderCertification::class);
    }

    /** @return HasOne<PackingRule, $this> */
    public function packingRule(): HasOne
    {
        return $this->hasOne(PackingRule::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return HasMany<OrderLineSetup, $this> */
    public function lineSetups(): HasMany
    {
        return $this->hasMany(OrderLineSetup::class);
    }

    /** @return HasOne<OrderPlan, $this> */
    public function plan(): HasOne
    {
        return $this->hasOne(OrderPlan::class);
    }

    /** @return HasMany<MaterialReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(MaterialReceipt::class);
    }

    /** @return HasMany<Batch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    /** @return HasMany<OrderStage, $this> */
    public function stages(): HasMany
    {
        return $this->hasMany(OrderStage::class);
    }

    /** @return HasMany<LineAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(LineAllocation::class);
    }

    /** @return HasMany<Lay, $this> */
    public function lays(): HasMany
    {
        return $this->hasMany(Lay::class);
    }

    /** @return HasMany<Bundle, $this> */
    public function bundles(): HasMany
    {
        return $this->hasMany(Bundle::class);
    }

    /** @return HasMany<Carton, $this> */
    public function cartons(): HasMany
    {
        return $this->hasMany(Carton::class);
    }

    /** @return HasMany<PackingList, $this> */
    public function packingLists(): HasMany
    {
        return $this->hasMany(PackingList::class);
    }

    /** Quantities, bill of materials and certifications can still change. */
    public function isEditable(): bool
    {
        return in_array($this->status, config('orders.editable_statuses'), true);
    }

    /** Neither closed nor cancelled. */
    public function isOpen(): bool
    {
        return ! in_array($this->status, ['closed', 'cancelled'], true);
    }
}
