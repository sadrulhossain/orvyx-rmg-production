<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $start_date
 * @property Carbon $end_date
 */
#[Fillable(['order_id', 'line_id', 'stage_key', 'start_date', 'end_date', 'quantity', 'smv', 'workers', 'efficiency_percent', 'hourly_target'])]
class LineAllocation extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_id' => 'integer', 'line_id' => 'integer', 'start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'quantity' => 'integer', 'smv' => 'decimal:3', 'workers' => 'integer', 'efficiency_percent' => 'decimal:2', 'hourly_target' => 'integer'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Line, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class);
    }
}
