<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['garment_type', 'process_key', 'name', 'sequence', 'complicated', 'delicate'])]
class GarmentProcess extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sequence' => 'integer', 'complicated' => 'boolean', 'delicate' => 'boolean'];
    }
}
