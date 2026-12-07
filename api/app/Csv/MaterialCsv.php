<?php

namespace App\Csv;

use App\Http\Requests\Api\V1\StoreMaterialRequest;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Category and unit are written by their codes. */
final class MaterialCsv extends CsvSheet
{
    /** @var array<string, int>|null */
    private ?array $categories = null;

    /** @var array<string, int>|null */
    private ?array $units = null;

    public function name(): string
    {
        return 'materials';
    }

    public function columns(): array
    {
        return ['code', 'name', 'category_code', 'unit_code', 'composition', 'specification', 'wastage_percent', 'is_active'];
    }

    public function query(): Builder
    {
        return Material::query()->with(['category', 'unit']);
    }

    public function export(Model $model): array
    {
        /** @var Material $model */
        return [
            $model->code, $model->name, $model->category->code, $model->unit->code,
            $model->composition, $model->specification, (string) $model->wastage_percent, $model->is_active ? 1 : 0,
        ];
    }

    public function attributes(array $row): array
    {
        $attributes = $this->plain($row, ['code', 'name', 'composition', 'specification', 'wastage_percent', 'is_active'], ['wastage_percent', 'is_active']);
        $attributes['code'] = strtoupper((string) ($attributes['code'] ?? ''));

        // An unknown code becomes 0, which fails the "exists" rule.
        if (array_key_exists('category_code', $row)) {
            $this->categories ??= MaterialCategory::query()->pluck('id', 'code')->all();
            $attributes['material_category_id'] = $this->categories[strtoupper($row['category_code'])] ?? 0;
        }

        if (array_key_exists('unit_code', $row)) {
            $this->units ??= Unit::query()->pluck('id', 'code')->all();
            $attributes['unit_id'] = $this->units[strtolower($row['unit_code'])] ?? 0;
        }

        return $attributes;
    }

    public function rules(?Model $existing): array
    {
        return StoreMaterialRequest::fields($existing);
    }

    public function messages(): array
    {
        return [
            'material_category_id.exists' => 'category_code is not a known material category.',
            'material_category_id.required' => 'category_code is required.',
            'unit_id.exists' => 'unit_code is not a known unit.',
            'unit_id.required' => 'unit_code is required.',
        ];
    }
}
