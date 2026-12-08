<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['line_id', 'order_id', 'stage_key', 'work_date', 'hour', 'quantity_in', 'quantity_out', 'quantity_rejected', 'quantity_reworked'])]
class LineHourOutput extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'hour' => 'integer',
            'work_date' => 'date:Y-m-d',
            'quantity_in' => 'integer',
            'quantity_out' => 'integer',
            'quantity_rejected' => 'integer',
            'quantity_reworked' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
