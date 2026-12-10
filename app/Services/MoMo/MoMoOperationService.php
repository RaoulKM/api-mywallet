<?php

namespace App\Services\MoMo;

use App\Jobs\PollMoMoOperation;
use App\Models\MoMoOperation;
use App\Models\Refund;
use App\Models\SavingsTransaction;
use App\Models\Transfer;
use App\Services\RefundService;
use App\Services\SavingsService;
use App\Services\TransferService;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Cycle de vie d'une opération MoMo : création (X-Reference-Id unique), envoi,
 * mise à jour par callback ou polling, puis notification du service métier concerné.
 */
class MoMoOperationService
{
    public function __construct(private MoMoClient $client) {}

    public function start(Model $operable, string $product, string $msisdn, float|string $amount, string $externalId, int $attempt = 1, ?string $message = null): MoMoOperation
    {
        $op = MoMoOperation::create([
            'reference_id' => (string) Str::uuid(),
            'product' => $product,
            'kind' => $product === 'collection' ? 'requesttopay' : 'transfer',
            'operable_type' => $operable->getMorphClass(),
            'operable_id' => $operable->getKey(),
            'msisdn' => $msisdn,
            'amount' => $amount,
            'currency' => config('momo.currency'),
            'external_id' => $externalId,
            'payer_message' => $message ?? 'MyWallet '.$externalId,
            'payee_note' => 'MyWallet '.$externalId,
            'attempt' => $attempt,
        ]);

        try {
            [$accepted, $reason] = $product === 'collection' ? $this->client->requestToPay($op) : $this->client->transfer($op);
        } catch (\Throwable $e) {
            Log::error('MoMo initiate failed', ['op' => $op->id, 'error' => $e->getMessage()]);
            [$accepted, $reason] = [false, 'MOMO_ERROR'];
        }

        if (! $accepted) {
            $this->finalize($op, 'FAILED', null, $reason ?? 'REQUEST_REJECTED');

            return $op->fresh();
        }

        $op->update(['status' => 'PENDING']);
        PollMoMoOperation::dispatch($op->id)->delay(now()->addSeconds(config('momo.poll_interval')));

        return $op;
    }

    /**
     * Asks MoMo for the status and applies it. Safe to call twice (callback + polling + client reads).
     * $minInterval: skip the call if the operation was polled less than N seconds ago.
     */
    public function refresh(MoMoOperation $op, int $minInterval = 0): MoMoOperation
    {
        if ($op->isFinal()) {
            return $op;
        }
        if ($minInterval > 0 && $op->last_polled_at && $op->last_polled_at->gt(now()->subSeconds($minInterval))) {
            return $op;
        }

        $result = $this->client->status($op);
        $op->update(['poll_count' => $op->poll_count + 1, 'last_polled_at' => now()]);

        $status = strtoupper($result['status'] ?? 'PENDING');
        $ageMinutes = $op->created_at->diffInMinutes(now());

        if (in_array($status, ['SUCCESSFUL', 'FAILED', 'EXPIRED'], true)) {
            $this->finalize($op, $status, $result['financialTransactionId'] ?? null, $this->reason($result));
        } elseif ($status === 'NOT_FOUND' && $op->poll_count >= 3) {
            // MoMo never registered the request: it can safely be closed as failed.
            $this->finalize($op, 'FAILED', null, 'NOT_FOUND_AT_MOMO');
        } elseif ($op->product === 'collection' && $ageMinutes >= (int) Settings::get('momo.poll_timeout_minutes', 5)) {
            // Payer did not approve in time: no money was taken.
            $this->finalize($op, 'TIMEOUT', null, 'APPROVAL_TIMEOUT');
        } elseif ($op->product === 'disbursement' && $ageMinutes >= 24 * 60 && $status === 'PENDING') {
            // A payout pending for 24 h is escalated to the back-office (no automatic decision: money may have left).
            Log::warning('MoMo disbursement pending for 24h', ['op' => $op->id, 'ref' => $op->external_id]);
        }

        return $op->fresh();
    }

    /** Re-checks every unfinished MoMo operation of a business object (used when the app reads its status). */
    public function refreshFor(\Illuminate\Database\Eloquent\Model $operable, int $minInterval = 3): void
    {
        MoMoOperation::where('operable_type', $operable->getMorphClass())
            ->where('operable_id', $operable->getKey())
            ->whereNotIn('status', MoMoOperation::FINAL_STATUSES)
            ->get()
            ->each(fn ($op) => $this->refresh($op, $minInterval));
    }

    private function finalize(MoMoOperation $op, string $status, ?string $financialId, ?string $reason): void
    {
        $handled = DB::transaction(function () use ($op, $status, $financialId, $reason) {
            $locked = MoMoOperation::whereKey($op->id)->lockForUpdate()->first();
            if ($locked->isFinal()) {
                return false; // déjà traité par un autre processus
            }
            $locked->update([
                'status' => $status,
                'financial_transaction_id' => $financialId,
                'reason' => $reason,
                'completed_at' => now(),
            ]);

            return true;
        });

        if ($handled) {
            $this->dispatchResult($op->fresh());
        }
    }

    private function dispatchResult(MoMoOperation $op): void
    {
        match ($op->operable_type) {
            (new SavingsTransaction)->getMorphClass() => app(SavingsService::class)->onMoMoResult($op),
            (new Transfer)->getMorphClass() => app(TransferService::class)->onMoMoResult($op),
            (new Refund)->getMorphClass() => app(RefundService::class)->onMoMoResult($op),
        };
    }

    private function reason(?array $result): ?string
    {
        $r = $result['reason'] ?? null;

        return is_array($r) ? ($r['code'] ?? json_encode($r)) : $r;
    }
}
