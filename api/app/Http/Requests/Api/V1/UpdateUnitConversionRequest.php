<?php

namespace App\Http\Requests\Api\V1;

use App\Models\UnitConversion;

/** A conversion is always sent whole, so the rules are those of a new one. */
class UpdateUnitConversionRequest extends StoreUnitConversionRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', UnitConversion::class) ?? false;
    }
}
