<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property list<string> $after
 */
#[Fillable(['order_id', 'key', 'label', 'type', 'after', 'rework_to', 'optional', 'outsourceable', 'enabled', 'outsourced', 'sort'])]
class OrderStage extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['after' => 'array', 'optional' => 'boolean', 'outsourceable' => 'boolean', 'enabled' => 'boolean', 'outsourced' => 'boolean', 'sort' => 'integer'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
