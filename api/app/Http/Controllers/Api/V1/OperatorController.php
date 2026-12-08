<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DefectEntry;
use App\Models\Operator;
use App\Models\StageCount;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OperatorController extends Controller
{
    /** Operators and which accounts are station computers */
    public function index(): JsonResponse
    {
        Gate::authorize('operators.view');

        return response()->json(['data' => [
            'operators' => Operator::query()->orderBy('code')->get()->map(self::row(...)),
            'accounts' => User::query()->whereNull('suspended_at')->orderBy('name')->get()
                ->reject(fn (User $u) => $u->isSuperadmin())->values()
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'is_station' => (bool) $u->getAttribute('is_station')]),
        ]]);
    }

    /** Add an operator */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('operators.create');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('operators', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'pin' => ['required', 'string', 'digits_between:4,8'],
        ]);

        $operator = Operator::query()->create(['code' => $data['code'], 'name' => $data['name'], 'pin_hash' => Hash::make($data['pin'])]);

        return response()->json(['data' => self::row($operator->refresh())], 201);
    }

    /** Rename, switch off, or give a new PIN (which also unlocks) */
    public function update(Request $request, Operator $operator): JsonResponse
    {
        Gate::authorize('operators.update');

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
            'pin' => ['sometimes', 'required', 'string', 'digits_between:4,8'],
        ]);

        if (isset($data['pin'])) {
            $data = [...$data, 'pin_hash' => Hash::make($data['pin']), 'failed_attempts' => 0, 'locked_until' => null];
            unset($data['pin']);
        }

        $operator->update($data);

        return response()->json(['data' => self::row($operator)]);
    }

    /** Delete an operator with no entries */
    public function destroy(Operator $operator): Response
    {
        Gate::authorize('operators.delete');

        if (StageCount::query()->where('operator_id', $operator->id)->exists() || DefectEntry::query()->where('operator_id', $operator->id)->exists()) {
            throw ValidationException::withMessages(['operator' => 'This operator has entries. Switch them off instead.']);
        }

        $operator->delete();

        return response()->noContent();
    }

    /** Make an account a station computer, or an ordinary account again */
    public function station(Request $request, User $user): Response
    {
        Gate::authorize('operators.update');

        $data = $request->validate(['is_station' => ['required', 'boolean']]);

        if ($user->isSuperadmin()) {
            throw ValidationException::withMessages(['is_station' => 'The superadmin cannot be a station.']);
        }

        $user->forceFill(['is_station' => $data['is_station']])->save();

        return response()->noContent();
    }

    /** @return array{id: int, code: string, name: string, is_active: bool, locked: bool} */
    private static function row(Operator $o): array
    {
        return ['id' => $o->id, 'code' => $o->code, 'name' => $o->name, 'is_active' => $o->is_active, 'locked' => (bool) $o->locked_until?->isFuture()];
    }
}
