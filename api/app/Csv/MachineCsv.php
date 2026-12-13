<?php

namespace App\Csv;

use App\Http\Requests\Api\V1\StoreMachineRequest;
use App\Models\Machine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class MachineCsv extends CsvSheet
{
    public function name(): string
    {
        return 'machines';
    }

    public function columns(): array
    {
        return ['code', 'name', 'machine_type', 'tag_number', 'status', 'is_active'];
    }

    public function query(): Builder
    {
        return Machine::query();
    }

    public function export(Model $model): array
    {
        /** @var Machine $model */
        return [$model->code, $model->name, $model->machine_type, $model->tag_number, $model->status, $model->is_active ? 1 : 0];
    }

    public function attributes(array $row): array
    {
        $attributes = $this->plain($row, $this->columns(), ['is_active']);
        $attributes['code'] = strtoupper((string) ($attributes['code'] ?? ''));

        return $attributes;
    }

    public function rules(?Model $existing): array
    {
        return StoreMachineRequest::fields($existing);
    }
}
