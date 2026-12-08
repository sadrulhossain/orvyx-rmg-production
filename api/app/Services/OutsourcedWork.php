<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OutsourcedJob;
use App\Models\StageCount;
use Illuminate\Validation\ValidationException;

/** A stage done outside: sending is its input, what comes back is its output. */
class OutsourcedWork
{
    public function __construct(private readonly FloorTracking $floor) {}

    public function send(OutsourcedJob $job, string $date, int $userId): void
    {
        $this->floor->onOrder($job->order_id, function (Order $order) use ($job, $date, $userId): void {
            $job->refresh();
            $this->requireStatus($job, ['draft'], 'This job is already sent.');
            $this->requireOutside($order, $job->stage_key);

            $job->update(['status' => 'sent', 'sent_date' => $date]);
            $this->count($job, $date, ['quantity_in' => $job->quantity], $userId);
        });
    }

    public function receive(OutsourcedJob $job, int $received, int $rejected, string $date, int $userId): void
    {
        $this->floor->onOrder($job->order_id, function () use ($job, $received, $rejected, $date, $userId): void {
            $job->refresh();
            $this->requireStatus($job, ['sent', 'partly_received'], 'Only a job that is out can be received.');
            $outstanding = $job->quantity - $job->received - $job->rejected;

            if ($received + $rejected < 1 || $received + $rejected > $outstanding) {
                throw ValidationException::withMessages(['received' => "Enter up to {$outstanding} pieces."]);
            }

            $job->update([
                'received' => $job->received + $received,
                'rejected' => $job->rejected + $rejected,
                'status' => $received + $rejected === $outstanding ? 'received' : 'partly_received',
            ]);
            $this->count($job, $date, ['quantity_out' => $received, 'quantity_rejected' => $rejected], $userId);
        });
    }

    /** Takes back a job entered by mistake, with everything counted from it. */
    public function remove(OutsourcedJob $job): void
    {
        if ($job->status === 'draft') {
            $job->delete();

            return;
        }

        $this->floor->onOrder($job->order_id, function () use ($job): void {
            $job->counts()->get()->each(fn (StageCount $c) => $this->floor->remove($c));
            $job->delete();
        });
    }

    public function requireOutside(Order $order, string $stageKey): void
    {
        if (! $this->floor->stage($order, $stageKey)->outsourced) {
            throw ValidationException::withMessages(['stage_key' => 'Mark this stage as done outside on the order first.']);
        }
    }

    /** @param  list<string>  $statuses */
    private function requireStatus(OutsourcedJob $job, array $statuses, string $message): void
    {
        if (! in_array($job->status, $statuses, true)) {
            throw ValidationException::withMessages(['job' => $message]);
        }
    }

    /** @param  array<string, int>  $values */
    private function count(OutsourcedJob $job, string $date, array $values, int $userId): void
    {
        $this->floor->add([
            'order_id' => $job->order_id, 'stage_key' => $job->stage_key, 'work_date' => $date, 'hour' => now()->hour,
            'outsourced_job_id' => $job->id, 'user_id' => $userId, ...$values,
        ]);
    }
}
