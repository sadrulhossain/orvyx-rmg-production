<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['order_line_setup_id', 'sequence', 'process_key', 'name', 'complicated', 'delicate', 'operators'])]
class OrderLineSetupProcess extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sequence' => 'integer', 'complicated' => 'boolean', 'delicate' => 'boolean', 'operators' => 'integer'];
    }

    /** @return BelongsTo<OrderLineSetup, $this> */
    public function setup(): BelongsTo
    {
        return $this->belongsTo(OrderLineSetup::class);
    }

    /** @return HasMany<OrderLineSetupMachine, $this> */
    public function machines(): HasMany
    {
        return $this->hasMany(OrderLineSetupMachine::class);
    }
}
