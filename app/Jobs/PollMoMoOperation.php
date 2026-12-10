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

        $op = $service->refresh($op);

        if (! $op->isFinal()) {
            // intervalle croissant : 15 s, 30 s, 45 s… plafonné à 5 min
            $delay = min(300, config('momo.poll_interval') * max(1, $op->poll_count));
            self::dispatch($op->id)->delay(now()->addSeconds($delay));
        }
    }
}
