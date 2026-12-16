<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['order_id', 'number', 'line_id', 'packing_list_id', 'pieces', 'follows_rule', 'weight_kg', 'dimensions'])]
class Carton extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'number' => 'integer',
            'line_id' => 'integer',
            'pieces' => 'integer',
            'follows_rule' => 'boolean',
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

    /** @return HasMany<CartonLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CartonLine::class);
    }

    /** @return HasMany<StageCount, $this> */
    public function counts(): HasMany
    {
        return $this->hasMany(StageCount::class);
    }
}
