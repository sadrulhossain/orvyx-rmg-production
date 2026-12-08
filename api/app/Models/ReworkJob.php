<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['defect_entry_id', 'order_id', 'line_id', 'from_stage', 'to_stage', 'quantity', 'passed', 'rejected', 'reject_grade', 'status'])]
class ReworkJob extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'open', 'passed' => 0, 'rejected' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'line_id' => 'integer',
            'quantity' => 'integer',
            'passed' => 'integer',
            'rejected' => 'integer',
        ];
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

    /** @return BelongsTo<DefectEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(DefectEntry::class, 'defect_entry_id');
    }

    /** @return HasMany<PartRecovery, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(PartRecovery::class);
    }
}
