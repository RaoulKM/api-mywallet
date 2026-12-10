<?php

namespace App\Console\Commands;

use App\Models\MoMoOperation;
use App\Services\MoMo\MoMoOperationService;
use Illuminate\Console\Command;

class PollPendingMoMo extends Command
{
    protected $signature = 'momo:poll-pending {--limit=100}';
    protected $description = 'Re-reads the status of MoMo operations still PENDING';

    public function handle(MoMoOperationService $service): int
    {
        $ops = MoMoOperation::where('status', 'PENDING')
            ->where('created_at', '<', now()->subSeconds(30))
            ->where(fn ($q) => $q->whereNull('last_polled_at')->orWhere('last_polled_at', '<', now()->subMinute()))
            ->orderBy('id')->limit((int) $this->option('limit'))->get();

        foreach ($ops as $op) {
            $op = $service->refresh($op);
            $this->line("{$op->external_id} ({$op->product}) → {$op->status}");
        }
        $this->info($ops->count().' operation(s) checked.');

        return self::SUCCESS;
    }
}
