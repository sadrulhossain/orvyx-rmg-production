<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Analytics;
use App\Services\Reports;
use App\Support\Csv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const MAX_DAYS = 92;

    public function __construct(private readonly Reports $reports) {}

    /**
     * A report for a period
     *
     * `report` is `production`, `quality`, `fabric`, `stations` or `rework`. Without dates: the last 30 days.
     */
    public function show(Request $request, string $report): JsonResponse
    {
        Gate::authorize('reports.view');
        [$from, $to] = $this->period($request, $report);

        return response()->json(['data' => ['from' => $from, 'to' => $to, ...$this->reports->build($report, $from, $to)]]);
    }

    /** The same report as CSV */
    public function export(Request $request, string $report): StreamedResponse
    {
        Gate::authorize('reports.view');
        [$from, $to] = $this->period($request, $report);
        $table = $this->reports->build($report, $from, $to);

        return Csv::table("{$report}-{$from}-{$to}", $table['columns'], $table['rows']);
    }

    /**
     * Checks the report's name, then reads the period.
     *
     * @return array{string, string}
     */
    private function period(Request $request, string $report): array
    {
        abort_unless(in_array($report, Reports::NAMES, true), 404);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $to = $data['to'] ?? Analytics::today();
        $from = $data['from'] ?? now()->parse($to)->subDays(29)->format('Y-m-d');
        $days = now()->parse($from)->diffInDays(now()->parse($to), false);

        if ($days < 0 || $days >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'Choose a period of up to '.self::MAX_DAYS.' days.']);
        }

        return [$from, $to];
    }
}
