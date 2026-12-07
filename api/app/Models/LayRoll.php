<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['lay_id', 'roll_number', 'shade_lot', 'plies', 'fabric_used'])]
class LayRoll extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['plies' => 'integer', 'fabric_used' => 'decimal:4'];
    }
}
