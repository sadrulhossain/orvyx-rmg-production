<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** @property list<array{size_id: int, quantity: int}>|null $size_ratio */
#[Fillable(['order_id', 'method', 'pieces_per_carton', 'size_ratio', 'instructions'])]
class PackingRule extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pieces_per_carton' => 'integer', 'size_ratio' => 'array'];
    }
}
