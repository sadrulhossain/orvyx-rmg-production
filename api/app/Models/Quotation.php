<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $status
 * @property string $currency
 * @property string $exchange_rate
 * @property int $order_quantity
 * @property int $production_days
 * @property int|null $lines_required
 * @property int|null $normal_rate
 * @property int|null $profit_amount
 * @property string|null $profit_percent
 * @property list<array{colour_id: int, quantity: int|null}>|null $colours
 * @property array<int, int>|null $size_ratio
 * @property int|null $batch_price
 * @property int|null $unit_price
 */
#[Fillable(['number', 'style_id', 'buyer_id', 'status', 'currency', 'exchange_rate', 'order_quantity', 'production_days', 'total_lines', 'lines_required', 'machines_per_line', 'normal_rate', 'profit_amount', 'profit_percent', 'colours', 'size_ratio', 'batch_price', 'unit_price', 'order_id', 'notes'])]
class Quotation extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'currency' => 'USD'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'style_id' => 'integer', 'buyer_id' => 'integer', 'order_id' => 'integer', 'exchange_rate' => 'decimal:6',
            'order_quantity' => 'integer', 'production_days' => 'integer', 'total_lines' => 'integer', 'lines_required' => 'integer',
            'machines_per_line' => 'integer', 'normal_rate' => 'integer', 'profit_amount' => 'integer', 'profit_percent' => 'decimal:2',
            'colours' => 'array', 'size_ratio' => 'array', 'batch_price' => 'integer', 'unit_price' => 'integer',
        ];
    }

    /** @return BelongsTo<Style, $this> */
    public function style(): BelongsTo
    {
        return $this->belongsTo(Style::class);
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<QuotationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
