<?php

namespace App\Csv;

use App\Http\Requests\Api\V1\StoreColourRequest;
use App\Models\Colour;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class ColourCsv extends CsvSheet
{
    public function name(): string
    {
        return 'colours';
    }

    public function columns(): array
    {
        return ['code', 'name', 'hex', 'is_active'];
    }

    public function query(): Builder
    {
        return Colour::query();
    }

    public function export(Model $model): array
    {
        /** @var Colour $model */
        return [$model->code, $model->name, $model->hex, $model->is_active ? 1 : 0];
    }

    public function attributes(array $row): array
    {
        $attributes = $this->plain($row, $this->columns(), ['is_active']);
        $attributes['code'] = strtoupper((string) ($attributes['code'] ?? ''));

        return $attributes;
    }

    public function rules(?Model $existing): array
    {
        return StoreColourRequest::fields($existing);
    }
}
