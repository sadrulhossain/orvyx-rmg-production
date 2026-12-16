<?php

namespace App\Services;

use App\Models\Line;
use App\Models\Order;
use App\Models\QcCheck;
use App\Models\QcDefect;
use App\Models\StageCount;
use App\Models\StationUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * The stations and check points after sewing. They write to the stage ledger, so the balance of a stage and what
 * packing may take follow from them. At a check: checked = good + defective, and
 * defective = reworked + recovered + scrapped + open. Reworked and recovered pieces join the good count.
 */
class Stations
{
    public function __construct(private readonly FloorTracking $floor) {}

    /** A station with a user takes entries only from them, and from those who work on every line. */
    public function requireOwner(User $user, string $key): void
    {
        if ($user->can('floor_tracking.all_lines')) {
            return;
        }

        $owner = StationUser::query()->where('station_key', $key)->value('user_id');

        abort_if($owner !== null && (int) $owner !== $user->id, 403, 'Another user records this station.');
    }

    /** Replaces what a station recorded for an order on a day. */
    public function count(int $orderId, string $key, string $date, int $in, int $out, int $userId): void
    {
        $this->floor->onOrder($orderId, function (Order $order) use ($key, $date, $in, $out, $userId): void {
            $this->floor->stage($order, $key);

            $this->entries($order->id, $key)->where('work_date', $date)->get()->each(fn (StageCount $c) => $this->floor->remove($c));

            if ($in + $out > 0) {
                $this->floor->add([
                    'order_id' => $order->id, 'stage_key' => $key, 'work_date' => $date, 'hour' => 0,
                    'quantity_in' => $in, 'quantity_out' => $out, 'user_id' => $userId,
                ]);
            }
        });
    }

    /**
     * What a station itself typed: no line, and not made by a check, carton or outside job.
     *
     * @return Builder<StageCount>
     */
    public function entries(int $orderId, string $key)
    {
        return StageCount::query()->where('order_id', $orderId)->where('stage_key', $key)
            ->whereNull(['line_id', 'bundle_id', 'qc_check_id', 'defect_entry_id', 'carton_id', 'outsourced_job_id']);
    }

    /**
     * The processes a check can send a piece back to: the order's working stages up to the check point.
     *
     * @return array<string, string> key => label
     */
    public function processes(Order $order, string $checkKey): array
    {
        $found = [];

        foreach ($order->stages()->where('enabled', true)->orderBy('sort')->get() as $stage) {
            if ($stage->key === $checkKey) {
                break;
            }

            if (! in_array($stage->type, ['quality', 'packing'], true)) {
                $found[$stage->key] = $stage->label;
            }
        }

        return $found;
    }

    /** @param  array<string, mixed>  $data */
    public function check(string $key, array $data, int $userId): QcCheck
    {
        return $this->floor->onOrder((int) $data['order_id'], function (Order $order) use ($key, $data, $userId): QcCheck {
            $this->floor->stage($order, $key);
            $line = null;

            if ($key === config('stations.line_qc')) {
                $line = Line::query()->with('section')->find($data['line_id'] ?? null);

                if ($line === null || ! $line->is_active || $line->section->stage_type !== 'sewing') {
                    $this->refuse('line_id', 'Choose an active sewing line.');
                }
            }

            $processes = $this->processes($order, $key);
            $defects = array_values($data['defects'] ?? []);
            $defective = (int) array_sum(array_column($defects, 'quantity'));
            $checked = (int) $data['checked'];

            foreach ($defects as $i => $defect) {
                if (! isset($processes[$defect['process']])) {
                    $this->refuse("defects.{$i}.process", 'Choose a process of this order before the check.');
                }
            }

            if ($defective > $checked) {
                $this->refuse('checked', 'More pieces are defective than were checked.');
            }

            $check = QcCheck::query()->create([
                'order_id' => $order->id, 'stage_key' => $key, 'line_id' => $line?->id, 'work_date' => $data['work_date'],
                'checked' => $checked, 'defective' => $defective, 'user_id' => $userId,
            ]);

            foreach ($defects as $defect) {
                $check->defects()->create(['process_key' => $defect['process'], 'quantity' => (int) $defect['quantity']]);
            }

            $this->ledger($check, $data['work_date'], $userId, ['quantity_in' => $checked, 'quantity_out' => $checked - $defective]);

            return $check;
        });
    }

    /**
     * How some of the open defective pieces ended, and the faulty parts left over.
     *
     * @param  array<string, mixed>  $data
     */
    public function resolve(QcDefect $defect, array $data, int $userId): void
    {
        $this->floor->onOrder($defect->check->order_id, function (Order $order) use ($defect, $data, $userId): void {
            $defect->refresh();
            $reworked = (int) ($data['reworked'] ?? 0);
            $recovered = (int) ($data['recovered'] ?? 0);
            $scrapped = (int) ($data['scrapped'] ?? 0);
            $total = $reworked + $recovered + $scrapped;
            $parts = array_values($data['parts'] ?? []);

            if ($total === 0 && $parts === []) {
                $this->refuse('reworked', 'Enter how the pieces ended.');
            }

            if ($total > $defect->open()) {
                $this->refuse('reworked', "Only {$defect->open()} pieces are still open.");
            }

            $processes = $this->processes($order, $defect->check->stage_key);

            foreach ($parts as $i => $part) {
                if (! isset($processes[$part['process']])) {
                    $this->refuse("parts.{$i}.process", 'Choose a process of this order before the check.');
                }
            }

            $defect->update([
                'reworked' => $defect->reworked + $reworked, 'recovered' => $defect->recovered + $recovered, 'scrapped' => $defect->scrapped + $scrapped,
            ]);

            foreach ($parts as $part) {
                $defect->parts()->create(['part' => $part['part'], 'process_key' => $part['process'], 'quantity' => (int) $part['quantity']]);
            }

            if ($total > 0) {
                $this->ledger($defect->check, $data['work_date'], $userId, [
                    'quantity_out' => $reworked + $recovered, 'quantity_reworked' => $reworked, 'quantity_rejected' => $scrapped,
                ]);
            }
        });
    }

    /** Takes back a wrong check with its outcomes and counts. */
    public function remove(QcCheck $check): void
    {
        $this->floor->onOrder($check->order_id, function () use ($check): void {
            StageCount::query()->where('qc_check_id', $check->id)->get()->each(fn (StageCount $c) => $this->floor->remove($c));
            $check->delete();
        });
    }

    /** @param  array<string, int>  $values */
    private function ledger(QcCheck $check, string $date, int $userId, array $values): void
    {
        $this->floor->add([
            'order_id' => $check->order_id, 'stage_key' => $check->stage_key, 'line_id' => $check->line_id, 'qc_check_id' => $check->id,
            'work_date' => $date, 'hour' => 0, 'user_id' => $userId, ...$values,
        ]);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
