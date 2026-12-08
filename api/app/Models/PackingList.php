<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['order_id', 'number', 'notes'])]
class PackingList extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'number' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<Carton, $this> */
    public function cartons(): HasMany
    {
        return $this->hasMany(Carton::class);
    }

    /** @return HasOne<DeliveryOut, $this> */
    public function delivery(): HasOne
    {
        return $this->hasOne(DeliveryOut::class);
    }
}
