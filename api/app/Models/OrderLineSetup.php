<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $start_date
 * @property Carbon $end_date
 */
#[Fillable(['order_id', 'line_id', 'start_date', 'end_date', 'target_override'])]
class OrderLineSetup extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_id' => 'integer', 'line_id' => 'integer', 'start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'target_override' => 'integer'];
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

    /** @return HasMany<OrderLineSetupProcess, $this> */
    public function processes(): HasMany
    {
        return $this->hasMany(OrderLineSetupProcess::class)->orderBy('sequence')->orderBy('id');
    }

    /** @return HasMany<LineSetupMove, $this> */
    public function moves(): HasMany
    {
        return $this->hasMany(LineSetupMove::class);
    }
}
