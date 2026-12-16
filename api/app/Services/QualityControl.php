<?php

namespace App\Services;

use App\Models\DefectCode;
use App\Models\DefectEntry;
use App\Models\Line;
use App\Models\Order;
use App\Models\ReworkJob;
use App\Models\StageCount;
use Illuminate\Validation\ValidationException;

/** Defects, what happens to the faulty pieces, and rework. */
class QualityControl
{
    public function __construct(private readonly FloorTracking $floor) {}

    /** @param  array<string, mixed>  $data */
    public function record(array $data, int $userId): DefectEntry
    {
        return $this->floor->onOrder((int) $data['order_id'], function (Order $order) use ($data, $userId): DefectEntry {
            $stage = $this->floor->stage($order, $data['stage_key']);

            if ($stage->type === 'cutting') {
                $this->refuse('stage_key', 'Faulty panels are replaced on the cutting screen.');
            }

            if (! Line::query()->whereKey($data['line_id'])->where('is_active', true)->exists()) {
                $this->refuse('line_id', 'Choose an active line.');
            }

            $bundle = $this->floor->bundle($order, $data['bundle_code'] ?? null);

            $entry = DefectEntry::query()->create([
                ...collect($data)->only(['order_id', 'stage_key', 'line_id', 'defect_code', 'operation_id', 'operator_ref', 'quantity', 'action', 'work_date', 'hour'])->all(),
                'reject_grade' => $data['action'] === 'rejected' ? $data['reject_grade'] : null,
                'severity' => DefectCode::query()->where('code', $data['defect_code'])->value('severity'),
                'bundle_id' => $bundle?->id,
                'piece_numbers' => Cutting::pieceNumbers($bundle, $data['piece_numbers'] ?? null, (int) $data['quantity']),
                'user_id' => $userId,
            ]);

            if ($data['action'] === 'rework') {
                $back = $stage->rework_to;
                $to = $back !== null && $order->stages()->where('key', $back)->where('enabled', true)->exists() ? $back : $stage->key;

                ReworkJob::query()->create([
                    'defect_entry_id' => $entry->id, 'order_id' => $order->id, 'line_id' => $entry->line_id,
                    'from_stage' => $stage->key, 'to_stage' => $to, 'quantity' => $entry->quantity,
                ]);
                $this->count($entry, ['quantity_reworked' => $entry->quantity]);
            }

            if ($data['action'] === 'rejected') {
                $this->count($entry, ['quantity_rejected' => $entry->quantity]);

                if ($bundle !== null) {
                    $this->floor->checkBundle($bundle, $stage->key);
                }
            }

            return $entry;
        });
    }

    /**
     * The pieces come back: those that passed stay in the stage that found them, the rest are rejected there.
     *
     * @param  array<string, mixed>  $data
     */
    public function finish(ReworkJob $job, array $data, int $userId): void
    {
        $this->floor->onOrder($job->order_id, function () use ($job, $data, $userId): void {
            $job->refresh();
            $passed = (int) $data['passed'];
            $rejected = (int) $data['rejected'];

            if ($job->status !== 'open') {
                $this->refuse('passed', 'This rework is already finished.');
            }

            if ($passed + $rejected !== $job->quantity) {
                $this->refuse('passed', "Passed and rejected must add up to {$job->quantity}.");
            }

            $job->update(['status' => 'done', 'passed' => $passed, 'rejected' => $rejected, 'reject_grade' => $rejected > 0 ? $data['reject_grade'] : null]);

            foreach ($data['parts'] ?? [] as $part) {
                $job->parts()->create(['part' => $part['part'], 'quantity' => $part['quantity']]);
            }

            if ($rejected > 0) {
                $this->count($job->entry, ['quantity_rejected' => $rejected, 'work_date' => $data['work_date'], 'hour' => $data['hour'], 'user_id' => $userId]);
            }
        });
    }

    /** Takes back a defect entry with its rework and counts. */
    public function remove(DefectEntry $entry): void
    {
        $this->floor->onOrder($entry->order_id, function () use ($entry): void {
            $entry->counts()->get()->each(fn (StageCount $c) => $this->floor->remove($c));
            $entry->reworkJobs()->get()->each(fn (ReworkJob $j) => $j->delete());
            $entry->delete();
        });
    }

    /** @param  array<string, mixed>  $values */
    private function count(DefectEntry $entry, array $values): void
    {
        $this->floor->add([
            'order_id' => $entry->order_id, 'stage_key' => $entry->stage_key, 'line_id' => $entry->line_id,
            'bundle_id' => $entry->getAttribute('bundle_id'), 'work_date' => $entry->getAttribute('work_date'),
            'hour' => $entry->hour, 'user_id' => $entry->getAttribute('user_id'), 'defect_entry_id' => $entry->id, ...$values,
        ]);
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
