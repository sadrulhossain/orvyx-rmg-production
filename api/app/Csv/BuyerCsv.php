<?php

namespace App\Csv;

use App\Http\Requests\Api\V1\StoreBuyerRequest;
use App\Models\Buyer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class BuyerCsv extends CsvSheet
{
    public function name(): string
    {
        return 'buyers';
    }

    public function columns(): array
    {
        return ['code', 'name', 'country', 'contact_person', 'email', 'phone', 'address', 'is_active'];
    }

    public function query(): Builder
    {
        return Buyer::query();
    }

    public function export(Model $model): array
    {
        /** @var Buyer $model */
        return [$model->code, $model->name, $model->country, $model->contact_person, $model->email, $model->phone, $model->address, $model->is_active ? 1 : 0];
    }

    public function attributes(array $row): array
    {
        $attributes = $this->plain($row, $this->columns(), ['is_active']);
        $attributes['code'] = strtoupper((string) ($attributes['code'] ?? ''));

        return $attributes;
    }

    public function rules(?Model $existing): array
    {
        return StoreBuyerRequest::fields($existing);
    }
}
