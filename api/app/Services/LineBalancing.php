<?php

namespace App\Services;

use App\Models\LinePlan;
use App\Models\LinePlanOperation;
use App\Models\OperatorSkill;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Line balancing: operations are grouped into stations, each station has the operators its operations need, and
 * the slowest station sets the pace of the whole line. All arithmetic is in whole numbers (SMV in thousandths of
 * a minute) so rounding cannot move a result.
 */
/** @phpstan-type Station array{station_no: int, work_milli: int, operators: int, operations: list<array{id: int, name: string}>, first: int, last: int} */
class LineBalancing
{
    /**
     * Takt time, stations, bottleneck, balance efficiency and a suggested move.
     *
     * Takt is the minutes a piece may take to meet the hourly target (60 / target). A station's cycle is its work
     * content divided by its operators and by the plan's efficiency. Balance efficiency is the total work content over
     * (all operators x the slowest station's cycle), so a perfectly even line scores 100.
     *
     * @return array<string, mixed>
     */
    public function balance(LinePlan $plan): array
    {
        $stations = $this->stations($plan);
        $efficiency = (int) round((float) $plan->efficiency_percent * 100);
        $takt = intdiv(60_000_000, max(1, $plan->hourly_target));
        $workers = (int) $stations->sum('operators');
        $work = (int) $stations->sum('work_milli');
        $worst = $this->slowest($stations);

        $rows = $stations->map(function (array $s) use ($efficiency, $takt, $worst): array {
            $cycle = $s['operators'] > 0 && $efficiency > 0 ? intdiv($s['work_milli'] * 1000 * 10000, $s['operators'] * $efficiency) : 0;

            return [
                'station_no' => $s['station_no'],
                'operations' => $s['operations'],
                'work_content' => $this->minutes($s['work_milli'] * 1000),
                'operators' => $s['operators'],
                'cycle_time' => $this->minutes($cycle),
                'over_takt' => $cycle > $takt,
                'bottleneck' => $worst !== null && $s['station_no'] === $worst['station_no'],
            ];
        })->values();

        return [
            'hourly_target' => $plan->hourly_target,
            'efficiency_percent' => (string) $plan->efficiency_percent,
            'takt_time' => $this->minutes($takt),
            'stations' => $rows,
            'operators' => $workers,
            'work_content' => $this->minutes($work * 1000),
            'bottleneck' => $worst['station_no'] ?? null,
            'balance_efficiency' => $this->efficiencyOf($stations),
            'suggestion' => $this->suggest($stations),
        ];
    }

    /**
     * Moves operations to stations.
     *
     * @param  list<array{operation_id: int, station_no: int}>  $moves
     */
    public function assign(LinePlan $plan, array $moves): void
    {
        DB::transaction(function () use ($plan, $moves): void {
            $ids = $plan->operations()->pluck('id')->all();

            foreach ($moves as $move) {
                if (! in_array($move['operation_id'], $ids, true)) {
                    throw ValidationException::withMessages(['moves' => 'An operation is not part of this line setup.']);
                }

                LinePlanOperation::query()->whereKey($move['operation_id'])->update(['station_no' => $move['station_no']]);
            }
        });
    }

    /**
     * The skill matrix of a line setup: each operator on it against each operation, with the level they hold.
     *
     * @return array<string, mixed>
     */
    public function skills(LinePlan $plan): array
    {
        $plan->load(['operations.operatorAssignments.operator']);
        $operations = $plan->operations->sortBy([['sequence', 'asc'], ['id', 'asc']])->values();
        $operators = $operations->flatMap(fn (LinePlanOperation $op) => $op->operatorAssignments->pluck('operator'))->unique('id')->sortBy('name')->values();
        $levels = OperatorSkill::query()->whereIn('operator_id', $operators->pluck('id'))->whereIn('operation_id', $operations->pluck('operation_id')->filter())
            ->get()->groupBy('operator_id')->map(fn (Collection $rows) => $rows->pluck('level', 'operation_id'));

        return [
            'levels' => config('production.skill_levels'),
            'operations' => $operations->map(fn (LinePlanOperation $op) => ['id' => $op->id, 'operation_id' => $op->operation_id, 'name' => $op->name])->values(),
            'operators' => $operators->map(fn ($operator) => [
                'id' => $operator->id,
                'code' => $operator->code,
                'name' => $operator->name,
                'assigned_to' => $operations->filter(fn (LinePlanOperation $op) => $op->operatorAssignments->contains('operator_id', $operator->id))->pluck('id')->values(),
                'skills' => $operations->mapWithKeys(fn (LinePlanOperation $op) => [$op->id => $op->operation_id === null ? null : ($levels[$operator->id][$op->operation_id] ?? null)]),
            ])->values(),
        ];
    }

    /** Sets, or with a null level clears, how well an operator does an operation. */
    public function setSkill(LinePlan $plan, int $operatorId, int $planOperationId, ?int $level): void
    {
        $op = $plan->operations()->whereKey($planOperationId)->first();

        if ($op === null || $op->operation_id === null) {
            throw ValidationException::withMessages(['line_plan_operation_id' => 'Choose an operation of this line setup that is on the operation list.']);
        }

        if ($level !== null && ! array_key_exists($level, config('production.skill_levels'))) {
            throw ValidationException::withMessages(['level' => 'Choose a skill level from the list.']);
        }

        if ($level === null) {
            OperatorSkill::query()->where(['operator_id' => $operatorId, 'operation_id' => $op->operation_id])->get()->each->delete();

            return;
        }

        OperatorSkill::query()->updateOrCreate(['operator_id' => $operatorId, 'operation_id' => $op->operation_id], ['level' => $level]);
    }

    /**
     * Work and operators per station, in line order. An operation with no station of its own gets one after the last.
     *
     * @return Collection<int, Station>
     */
    private function stations(LinePlan $plan): Collection
    {
        $ops = $plan->operations()->orderBy('sequence')->orderBy('id')->get();
        $next = (int) $ops->max('station_no');
        /** @var array<int, Station> $groups */
        $groups = [];

        foreach ($ops as $op) {
            $no = $op->station_no ?? ++$next;
            $groups[$no] ??= ['station_no' => $no, 'work_milli' => 0, 'operators' => 0, 'operations' => [], 'first' => $op->sequence, 'last' => $op->sequence];
            $groups[$no]['work_milli'] += (int) round((float) $op->smv * 1000);
            $groups[$no]['operators'] += $op->operators_required;
            $groups[$no]['operations'][] = ['id' => $op->id, 'name' => $op->name];
            $groups[$no]['last'] = $op->sequence;
        }

        return collect($groups)->sortBy('first')->values();
    }

    /**
     * The station whose work per operator is highest, compared by cross-multiplying so there is no division.
     *
     * @param  Collection<int, Station>  $stations
     * @return Station|null
     */
    private function slowest(Collection $stations): ?array
    {
        $worst = null;

        foreach ($stations->where('operators', '>', 0) as $s) {
            if ($worst === null || $s['work_milli'] * $worst['operators'] > $worst['work_milli'] * $s['operators']) {
                $worst = $s;
            }
        }

        return $worst;
    }

    /** Balance efficiency in percent with two decimals: work x slowest operators / (all operators x slowest work). */
    /** @param  Collection<int, Station>  $stations */
    private function efficiencyOf(Collection $stations): ?string
    {
        $worst = $this->slowest($stations);
        $operators = (int) $stations->sum('operators');

        if ($worst === null || $worst['work_milli'] < 1) {
            return null;
        }

        $top = (int) $stations->sum('work_milli') * $worst['operators'] * 10000;
        $bottom = $operators * $worst['work_milli'];

        return $this->percent(intdiv($top * 2 + $bottom, $bottom * 2));
    }

    /**
     * The one move of a boundary operation to the next or previous station that raises balance efficiency most.
     *
     * @return array<string, mixed>|null
     */
    /**
     * @param  Collection<int, Station>  $stations
     * @return array<string, mixed>|null
     */
    private function suggest(Collection $stations): ?array
    {
        $worst = $this->slowest($stations);
        $now = $this->efficiencyOf($stations);

        if ($worst === null || $now === null || count($worst['operations']) < 2) {
            return null;
        }

        $index = $stations->search(fn (array $s) => $s['station_no'] === $worst['station_no']);
        $best = null;

        foreach ([[-1, array_key_first($worst['operations'])], [1, array_key_last($worst['operations'])]] as [$step, $at]) {
            $to = $stations->get($index + $step);

            if ($to === null) {
                continue;
            }

            $op = $worst['operations'][$at];
            $model = LinePlanOperation::query()->find($op['id']);
            $milli = (int) round((float) $model->smv * 1000);
            $trial = $stations->map(function (array $s) use ($worst, $to, $milli, $model): array {
                if ($s['station_no'] === $worst['station_no']) {
                    return [...$s, 'work_milli' => $s['work_milli'] - $milli, 'operators' => $s['operators'] - $model->operators_required];
                }

                return $s['station_no'] === $to['station_no'] ? [...$s, 'work_milli' => $s['work_milli'] + $milli, 'operators' => $s['operators'] + $model->operators_required] : $s;
            });
            $after = $this->efficiencyOf($trial);

            if ($after !== null && (float) $after > (float) $now && ($best === null || (float) $after > (float) $best['efficiency_after'])) {
                $best = ['operation_id' => $op['id'], 'name' => $op['name'], 'from_station' => $worst['station_no'], 'to_station' => $to['station_no'], 'efficiency_after' => $after];
            }
        }

        return $best;
    }

    /** Hundredths of a percent as a string with two decimals. */
    private function percent(int $hundredths): string
    {
        return intdiv($hundredths, 100).'.'.str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Millionths of a minute as a string with three decimals. */
    private function minutes(int $micro): string
    {
        $milli = intdiv($micro + 500, 1000);

        return intdiv($milli, 1000).'.'.str_pad((string) ($milli % 1000), 3, '0', STR_PAD_LEFT);
    }
}
