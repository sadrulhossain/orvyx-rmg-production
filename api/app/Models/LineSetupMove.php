<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** @property Carbon $effective_from */
#[Fillable(['order_line_setup_id', 'effective_from', 'reason', 'before', 'after', 'user_id'])]
class LineSetupMove extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['effective_from' => 'date:Y-m-d', 'before' => 'array', 'after' => 'array'];
    }
}
