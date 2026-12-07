<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['bundle_id', 'type', 'quantity', 'fabric_used', 'note'])]
class BundleEvent extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'fabric_used' => 'decimal:4'];
    }
}
