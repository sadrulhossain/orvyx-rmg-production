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

    public static function require(User $user, ?int $lineId): void
    {
        $ids = self::ids($user);

        abort_if($ids !== null && ! in_array($lineId, $ids, true), 403, 'You are not assigned to this line.');
    }
}
