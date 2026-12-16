<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $kind
 * @property int $position
 * @property string|null $cost_key
 * @property int|null $material_id
 * @property string|null $description
 * @property string|null $unit_label
 * @property string|null $quantity
 * @property int|null $unit_price
 * @property int $amount
 */
#[Fillable(['quotation_id', 'kind', 'position', 'cost_key', 'material_id', 'description', 'unit_label', 'quantity', 'unit_price', 'amount'])]
class QuotationLine extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer', 'material_id' => 'integer', 'quantity' => 'decimal:4', 'unit_price' => 'integer', 'amount' => 'integer'];
    }
}
