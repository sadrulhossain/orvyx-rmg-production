<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $return_date
 */
#[Fillable(['delivery_out_id', 'return_date', 'quantity', 'reason'])]
class BuyerReturn extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'return_date' => 'date:Y-m-d',
            'quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<DeliveryOut, $this> */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(DeliveryOut::class, 'delivery_out_id');
    }
}
