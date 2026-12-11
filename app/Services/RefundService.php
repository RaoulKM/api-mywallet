<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\MoMoOperation;
use App\Models\Refund;
use App\Models\Transfer;
use App\Services\MoMo\MoMoOperationService;
use App\Services\Notifier;
use App\Support\Reference;
use App\Support\Settings;

class RefundService
{
    public function __construct(private MoMoOperationService $momo) {}

    public function createFor(Transfer $transfer, ?Admin $admin = null, ?string $reason = null): Refund
    {
        if (! in_array($transfer->status, [Transfer::COLLECTED, Transfer::DISBURSING, Transfer::REFUND_FAILED], true)) {
            throw new ApiException('TRANSFER_NOT_REFUNDABLE');
        }
        if ($transfer->refunds()->whereIn('status', ['pending', 'processing', 'successful'])->exists()) {
            throw new ApiException('REFUND_EXISTS');
        }

        $transfer->update(['status' => Transfer::REFUND_PENDING]);

        $refund = Refund::create([
            'reference' => Reference::make('RFD'),
            'transfer_id' => $transfer->id,
            'user_id' => $transfer->sender_id,
            'msisdn' => $transfer->sender_msisdn,
            'amount' => $transfer->totalDebited(), // montant + frais
            'currency' => $transfer->currency,
            'status' => 'pending',
            'reason' => $reason,
            'initiated_by_admin_id' => $admin?->id,
        ]);

        $this->start($refund);

        return $refund->fresh();
    }

    public function start(Refund $refund): void
    {
        $refund->update(['status' => 'processing', 'attempts' => $refund->attempts + 1]);
        $refund->transfer->update(['status' => Transfer::REFUND_PENDING]);
        $this->momo->start($refund, 'disbursement', $refund->msisdn, $refund->amount, $refund->reference,
            attempt: $refund->attempts, message: __('messages.momo_refund', ['reference' => $refund->transfer->reference]));
    }

    public function onMoMoResult(MoMoOperation $op): void
    {
        /** @var Refund $refund */
        $refund = $op->operable;
        if ($refund->status !== 'processing') {
            return;
        }

        if ($op->status === 'SUCCESSFUL') {
            $refund->update(['status' => 'successful', 'completed_at' => now()]);
            $refund->transfer->update(['status' => Transfer::REFUNDED, 'completed_at' => now()]);
            app(Notifier::class)->send($refund->transfer->sender, 'transfer_refunded', ['amount' => $refund->amount], $refund->transfer->reference);

            return;
        }

        if ($refund->attempts < (int) Settings::get('momo.max_refund_attempts', 3)) {
            $this->start($refund);
        } else {
            $refund->update(['status' => 'failed', 'reason' => trim(($refund->reason ? $refund->reason.' | ' : '').'MoMo: '.$op->reason)]);
            $refund->transfer->update(['status' => Transfer::REFUND_FAILED]);
            app(Notifier::class)->send($refund->transfer->sender, 'refund_failed', ['amount' => $refund->amount], $refund->transfer->reference);
        }
    }

    /** Relance manuelle (back-office) d'un remboursement échoué. */
    public function retry(Refund $refund): void
    {
        if ($refund->status !== 'failed') {
            throw new ApiException('REFUND_NOT_RETRYABLE');
        }
        $this->start($refund);
    }
}
