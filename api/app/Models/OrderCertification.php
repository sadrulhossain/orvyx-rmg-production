<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['order_id', 'certification_code'])]
class OrderCertification extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [];
    }
}
