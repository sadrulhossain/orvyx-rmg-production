<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Line;
use App\Services\Analytics;
use App\Services\PlannerList;
use App\Support\LineScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AnalyticsController extends Controller
{
    public function __construct(private readonly Analytics $analytics) {}

    /**
     * Sections and lines on one day
     *
     * `date` defaults to today at the factory; `section_id` narrows to one section. Lines are limited to the
     * user's own unless they may see all.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('analytics.view');

        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'section_id' => ['nullable', 'integer']]);
        $date = $data['date'] ?? Analytics::today();
        $ids = LineScope::ids($request->user());

        $lines = Line::query()->with(['section', 'machines'])->where('is_active', true)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->when($data['section_id'] ?? null, fn ($q, $section) => $q->where('section_id', $section))
            ->orderBy('code')->get();
        $figures = collect($this->analytics->lines($lines, $date));

        $sections = $figures->groupBy('section_id')->map(fn ($rows) => [
            'id' => $rows[0]['section_id'],
            'name' => $rows[0]['section_name'],
            'output' => $rows->sum('output'),
            'attainment' => Analytics::percent($rows->sum('against_target'), $rows->sum('expected')),
            'efficiency' => Analytics::percent($rows->sum('earned_minutes'), $rows->sum('available_minutes')),
            'dhu' => Analytics::percent($rows->sum('defects'), $rows->sum('checked')),
            'right_first_time' => $rows->sum('checked') > 0 ? max(0, round(100 - $rows->sum('defects') * 100 / $rows->sum('checked'), 1)) : null,
            'behind' => $rows->where('behind', true)->count(),
            'lines' => $rows->values(),
        ])->sortBy('name')->values();

        return response()->json(['data' => [
            'date' => $date,
            'refresh_seconds' => (int) config('production.dashboard_refresh_seconds'),
            'sections' => $sections,
            'bottlenecks' => $this->analytics->bottlenecks(),
        ]]);
    }

    /** A line's output against target, hour by hour */
    public function line(Request $request, Line $line): JsonResponse
    {
        Gate::authorize('analytics.view');
        LineScope::require($request->user(), $line->id);
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->analytics->hours($line->load('section'), $data['date'] ?? Analytics::today())]);
    }

    /** What the planner has to act on */
    public function plannerList(PlannerList $list): JsonResponse
    {
        Gate::authorize('planner_list.view');

        return response()->json(['data' => $list->items(Analytics::today())]);
    }
}
