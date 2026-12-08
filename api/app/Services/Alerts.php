<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Line;
use App\Models\LineStaff;
use App\Models\User;
use App\Notifications\AlertDigest;
use App\Support\Settings;
use Illuminate\Support\Collection;

/** Tells the people concerned about lines behind target and materials running short. Each matter is told once. */
class Alerts
{
    public function __construct(private readonly Analytics $analytics, private readonly PlannerList $planner) {}

    /** @return int new alerts */
    public function send(): int
    {
        $today = Analytics::today();
        $users = User::query()->whereNull('suspended_at')->get()->filter(fn (User $u) => $u->can('notifications.view'));
        $new = [];

        $tell = function (Collection $to, string $key, string $kind, string $message, string $path) use (&$new): void {
            foreach ($to as $user) {
                $alert = Alert::query()->firstOrCreate(['user_id' => $user->id, 'key' => $key], compact('kind', 'message', 'path'));

                if ($alert->wasRecentlyCreated) {
                    $new[$user->id][] = $message;
                }
            }
        };

        $lines = Line::query()->with(['section', 'machines'])->where('is_active', true)->get();
        $staff = LineStaff::query()->get()->groupBy('line_id');
        $everywhere = $users->filter(fn (User $u) => $u->can('analytics.view') && $u->can('floor_tracking.all_lines'));

        foreach ($this->analytics->lines($lines, $today) as $line) {
            if (! $line['behind'] || $line['hours_worked'] < (int) config('production.alert_after_hours')) {
                continue;
            }

            $assigned = $users->whereIn('id', $staff->get($line['id'])?->pluck('user_id')->all() ?? []);
            $tell($everywhere->merge($assigned)->unique('id'), "behind:{$today}:{$line['id']}", 'behind',
                "Line {$line['code']} is at {$line['attainment']}% of target today.", '/live');
        }

        $buyers = $users->filter(fn (User $u) => $u->can('material_readiness.create'));

        foreach ($this->planner->shortages($today) as $short) {
            $tell($buyers, "shortage:{$short->order_id}:{$short->material_id}:{$short->need_by}", 'shortage',
                "{$short->order_number}: {$short->material} is short by {$short->short} {$short->unit}, needed {$short->need_by}.", '/shortages');
        }

        if (Settings::get('alert_emails')) {
            foreach ($new as $userId => $messages) {
                $users->firstWhere('id', $userId)?->notify(new AlertDigest($messages));
            }
        }

        return array_sum(array_map(count(...), $new));
    }
}
