<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_line_setup_process_id', 'machine_type', 'quantity'])]
class OrderLineSetupMachine extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    /** @return BelongsTo<OrderLineSetupProcess, $this> */
    public function process(): BelongsTo
    {
        return $this->belongsTo(OrderLineSetupProcess::class);
    }
}
