<?php

namespace App\Support;

use App\Models\LineStaff;
use App\Models\User;

/** Which lines a user works on. Floor roles see only their own lines. */
class LineScope
{
    /** @return list<int>|null null means every line */
    public static function ids(User $user): ?array
    {
        if ($user->can('floor_tracking.all_lines')) {
            return null;
        }

        return LineStaff::query()->where('user_id', $user->id)->pluck('line_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * A cutting table with a cutting user takes entries only from them (and from those who work on every line).
     * A table without one is open to anyone who may cut.
     */
    public static function requireTable(User $user, ?int $lineId): void
    {
        if ($user->can('floor_tracking.all_lines')) {
            return;
        }

        $owner = LineStaff::query()->where('line_id', $lineId)->value('user_id');

        abort_if($owner !== null && (int) $owner !== $user->id, 403, 'Another user records this cutting table.');
    }

    public static function require(User $user, ?int $lineId): void
    {
        $ids = self::ids($user);

        abort_if($ids !== null && ! in_array($lineId, $ids, true), 403, 'You are not assigned to this line.');
    }
}
