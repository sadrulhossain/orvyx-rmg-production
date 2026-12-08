<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $inspection_date
 */
#[Fillable(['order_id', 'inspection_date', 'lot_quantity', 'sample_size', 'accept_limit', 'defective', 'status', 'notes', 'user_id'])]
class Inspection extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'lot_quantity' => 'integer',
            'sample_size' => 'integer',
            'accept_limit' => 'integer',
            'defective' => 'integer',
            'inspection_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
