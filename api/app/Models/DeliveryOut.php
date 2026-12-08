<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $delivery_date
 */
#[Fillable(['packing_list_id', 'delivery_date', 'destination', 'vehicle', 'driver', 'notes'])]
class DeliveryOut extends Model
{
    use Auditable;

    protected $table = 'deliveries_out';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'delivery_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<PackingList, $this> */
    public function packingList(): BelongsTo
    {
        return $this->belongsTo(PackingList::class);
    }

    /** @return HasMany<BuyerReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(BuyerReturn::class, 'delivery_out_id');
    }
}
