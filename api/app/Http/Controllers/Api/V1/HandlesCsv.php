<?php

namespace App\Http\Controllers\Api\V1;

use App\Csv\CsvSheet;
use App\Support\Csv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait HandlesCsv
{
    abstract protected function sheet(): CsvSheet;

    /** Export as CSV */
    public function export(): StreamedResponse
    {
        Gate::authorize('viewAny', $this->sheet()->query()->getModel()::class);

        return Csv::export($this->sheet());
    }

    /**
     * Import from CSV
     *
     * Multipart field `file`. Rows are matched on `code`: new codes are created, known codes updated. All or nothing.
     */
    public function import(Request $request): JsonResponse
    {
        $model = $this->sheet()->query()->getModel()::class;
        Gate::authorize('create', $model);
        Gate::authorize('update', $model);

        $request->validate(['file' => ['required', 'file', 'extensions:csv,txt', 'max:2048']]);

        return response()->json(['data' => Csv::import($this->sheet(), $request->file('file'))]);
    }
}
