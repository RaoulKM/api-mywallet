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
            $accepted = $product === 'collection' ? $this->client->requestToPay($op) : $this->client->transfer($op);
        } catch (\Throwable $e) {
            Log::error('MoMo initiate failed', ['op' => $op->id, 'error' => $e->getMessage()]);
            $accepted = false;
        }

        if (! $accepted) {
            $this->finalize($op, 'FAILED', null, 'REQUEST_REJECTED');

            return $op->fresh();
        }

        $op->update(['status' => 'PENDING']);
        PollMoMoOperation::dispatch($op->id)->delay(now()->addSeconds(config('momo.poll_interval')));

        return $op;
    }

    /** Interroge MoMo et applique le statut. Sans danger si appelé deux fois (callback + polling). */
    public function refresh(MoMoOperation $op): MoMoOperation
    {
        if ($op->isFinal()) {
            return $op;
        }

        $result = $this->client->status($op);
        $op->update(['poll_count' => $op->poll_count + 1, 'last_polled_at' => now()]);

        $status = strtoupper($result['status'] ?? 'PENDING');

        if (in_array($status, ['SUCCESSFUL', 'FAILED', 'EXPIRED'], true)) {
            $this->finalize($op, $status, $result['financialTransactionId'] ?? null, $this->reason($result));
        } elseif ($op->product === 'collection'
            && $op->created_at->lt(now()->subMinutes((int) Settings::get('momo.poll_timeout_minutes', 10)))) {
            // Collection sans réponse : on abandonne (le payeur n'a pas validé). Un versement (disbursement)
            // n'est jamais clos par délai : on continue d'interroger MoMo jusqu'à un statut définitif.
            $this->finalize($op, 'TIMEOUT', null, 'POLL_TIMEOUT');
        }

        return $op->fresh();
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
