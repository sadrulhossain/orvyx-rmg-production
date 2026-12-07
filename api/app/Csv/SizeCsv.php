<?php

namespace App\Csv;

use App\Http\Requests\Api\V1\StoreSizeRequest;
use App\Models\Size;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class SizeCsv extends CsvSheet
{
    public function name(): string
    {
        return 'sizes';
    }

    public function columns(): array
    {
        return ['code', 'name', 'sort_order', 'is_active'];
    }

    public function query(): Builder
    {
        return Size::query();
    }

    public function export(Model $model): array
    {
        /** @var Size $model */
        return [$model->code, $model->name, $model->sort_order, $model->is_active ? 1 : 0];
    }

    public function attributes(array $row): array
    {
        $attributes = $this->plain($row, $this->columns(), ['sort_order', 'is_active']);
        $attributes['code'] = strtoupper((string) ($attributes['code'] ?? ''));

        return $attributes;
    }

    public function rules(?Model $existing): array
    {
        return StoreSizeRequest::fields($existing);
    }
}
