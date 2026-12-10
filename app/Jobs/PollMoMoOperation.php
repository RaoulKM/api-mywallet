<?php

namespace App\Jobs;

use App\Models\MoMoOperation;
use App\Services\MoMo\MoMoOperationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PollMoMoOperation implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $operationId) {}

    public function handle(MoMoOperationService $service): void
    {
        $op = MoMoOperation::find($this->operationId);
        if (! $op || $op->isFinal()) {
            return;
        }

        try {
            $op = $service->refresh($op);
        } catch (\Throwable $e) {
            report($e); // never lose the polling chain
        }

        if (! $op->fresh()->isFinal()) {
            // growing interval: 5 s, 10 s, 15 s... capped at 60 s
            $delay = min(60, config('momo.poll_interval') * max(1, $op->poll_count));
            self::dispatch($op->id)->delay(now()->addSeconds($delay));
        }
    }
}
