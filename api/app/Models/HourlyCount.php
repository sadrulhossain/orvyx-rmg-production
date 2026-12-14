<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** @property Carbon $work_date */
#[Fillable(['order_id', 'line_id', 'garment_type', 'work_date', 'day_number', 'hour', 'quantity', 'overtime', 'machines_assigned', 'machines_planned', 'user_id'])]
class HourlyCount extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer', 'line_id' => 'integer', 'work_date' => 'date:Y-m-d', 'day_number' => 'integer', 'hour' => 'integer',
            'quantity' => 'integer', 'overtime' => 'boolean', 'machines_assigned' => 'integer', 'machines_planned' => 'integer',
        ];
    }
}
