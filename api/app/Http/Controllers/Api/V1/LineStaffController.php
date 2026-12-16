<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Line;
use App\Models\LineStaff;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LineStaffController extends Controller
{
    /** Every line with the users who work on it, and the users to choose from */
    public function index(): JsonResponse
    {
        Gate::authorize('line_staff.view');

        $staff = LineStaff::query()->get()->groupBy('line_id');

        return response()->json(['data' => [
            'lines' => Line::query()->where('is_active', true)->orderBy('code')->get()->map(fn (Line $l) => [
                'id' => $l->id,
                'code' => $l->code,
                'name' => $l->name,
                'user_ids' => $staff->get($l->id)?->pluck('user_id')->values() ?? [],
            ]),
            'users' => User::query()->whereNull('suspended_at')->orderBy('name')->get(['id', 'name']),
        ]]);
    }

    /** Set who works on a line */
    public function update(Request $request, Line $line): JsonResponse
    {
        Gate::authorize('line_staff.update');

        $data = $request->validate([
            'user_ids' => ['present', 'array', 'max:100'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        if ($line->section->stage_type === 'cutting' && count($data['user_ids']) > 1) {
            throw ValidationException::withMessages(['user_ids' => 'A cutting table has one cutting user.']);
        }

        DB::transaction(function () use ($line, $data): void {
            LineStaff::query()->where('line_id', $line->id)->whereNotIn('user_id', $data['user_ids'])->get()
                ->each(fn (LineStaff $s) => $s->delete());

            foreach ($data['user_ids'] as $userId) {
                LineStaff::query()->firstOrCreate(['line_id' => $line->id, 'user_id' => $userId]);
            }
        });

        return $this->index();
    }
}
