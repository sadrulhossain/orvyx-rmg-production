<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $sent_date
 * @property Carbon|null $due_date
 */
#[Fillable(['order_id', 'stage_key', 'vendor', 'quantity', 'received', 'rejected', 'status', 'sent_date', 'due_date', 'notes'])]
class OutsourcedJob extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'received' => 0, 'rejected' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'quantity' => 'integer',
            'received' => 'integer',
            'rejected' => 'integer',
            'sent_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<StageCount, $this> */
    public function counts(): HasMany
    {
        return $this->hasMany(StageCount::class);
    }
}
