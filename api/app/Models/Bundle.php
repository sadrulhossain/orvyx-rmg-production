<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['order_id', 'lay_id', 'number', 'colour_id', 'size_id', 'shade_lot', 'quantity'])]
class Bundle extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['number' => 'integer', 'colour_id' => 'integer', 'size_id' => 'integer', 'quantity' => 'integer'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Lay, $this> */
    public function lay(): BelongsTo
    {
        return $this->belongsTo(Lay::class);
    }

    /** @return BelongsTo<Colour, $this> */
    public function colour(): BelongsTo
    {
        return $this->belongsTo(Colour::class);
    }

    /** @return BelongsTo<Size, $this> */
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }

    /** @return HasMany<BundleEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(BundleEvent::class);
    }
}
