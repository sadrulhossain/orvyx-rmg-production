<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** @property list<array<string, mixed>> $stages */
#[Fillable(['garment_type', 'stages'])]
class ProcessTemplate extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['stages' => 'array'];
    }
}
