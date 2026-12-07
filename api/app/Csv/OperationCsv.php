<?php

namespace App\Csv;

use App\Http\Requests\Api\V1\StoreOperationRequest;
use App\Models\Operation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class OperationCsv extends CsvSheet
{
    public function name(): string
    {
        return 'operations';
    }

    public function columns(): array
    {
        return ['code', 'name', 'stage_type', 'machine_type', 'smv', 'is_active'];
    }

    public function query(): Builder
    {
        return Operation::query();
    }

    public function export(Model $model): array
    {
        /** @var Operation $model */
        return [$model->code, $model->name, $model->stage_type, $model->machine_type, (string) $model->smv, $model->is_active ? 1 : 0];
    }

    public function attributes(array $row): array
    {
        $attributes = $this->plain($row, $this->columns(), ['is_active']);
        $attributes['code'] = strtoupper((string) ($attributes['code'] ?? ''));

        return $attributes;
    }

    public function rules(?Model $existing): array
    {
        return StoreOperationRequest::fields($existing);
    }
}
