<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $received_on
 */
#[Fillable(['order_id', 'material_id', 'quantity', 'received_on', 'note'])]
class MaterialReceipt extends Model
{
    use Auditable;

    protected $table = 'material_readiness';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['material_id' => 'integer', 'quantity' => 'decimal:4', 'received_on' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Material, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
