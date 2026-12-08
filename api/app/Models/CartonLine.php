<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['carton_id', 'colour_id', 'size_id', 'quantity'])]
class CartonLine extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'colour_id' => 'integer',
            'size_id' => 'integer',
            'quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<Colour, $this> */
    public function colour(): BelongsTo
    {
        return $this->belongsTo(Colour::class);
    }

    /** @return BelongsTo<Size, $this> */
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }
}
