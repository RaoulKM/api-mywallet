<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\MoMoOperation;
use App\Models\Transfer;
use App\Models\User;
use App\Services\MoMo\MoMoOperationService;
use App\Services\Notifier;
use App\Support\Reference;
use App\Support\Settings;


class TransferService
{
    public function __construct(private MoMoOperationService $momo, private RefundService $refunds) {}

    public function fee(float $amount): float
    {
        return round($amount * (float) Settings::get('fees.transfer_percent') / 100 + (float) Settings::get('fees.transfer_fixed'), 2);
    }

    public function create(User $sender, string $recipientPhone, float $amount, ?string $note = null): Transfer
    {
        if (! $sender->isActive()) {
            throw new ApiException('ACCOUNT_SUSPENDED');
        }
        if ($sender->sensitiveOpsLocked()) {
            throw new ApiException('ACCOUNT_SECURITY_LOCK');
        }
        if ($recipientPhone === $sender->phone) {
            throw new ApiException('SELF_TRANSFER');
        }
        $min = (float) Settings::get('limits.transfer_min');
        $max = (float) Settings::get('limits.transfer_max');
        if ($amount < $min || $amount > $max) {
            throw new ApiException('AMOUNT_OUT_OF_LIMITS', ['min' => $min, 'max' => $max]);
        }
        $today = (float) Transfer::where('sender_id', $sender->id)
            ->whereDate('created_at', today())
            ->whereNotIn('status', [Transfer::FAILED, Transfer::EXPIRED, Transfer::REFUNDED])
            ->sum('amount');
        if ($today + $amount > (float) Settings::get('limits.transfer_daily')) {
            throw new ApiException('DAILY_LIMIT_REACHED');
        }

        $recipient = User::where('phone', $recipientPhone)->first();
        $fee = $this->fee($amount);

        $transfer = Transfer::create([
            'reference' => Reference::make('TRF'),
            'sender_id' => $sender->id,
            'recipient_id' => $recipient?->id,
            'sender_msisdn' => $sender->phone,
            'recipient_msisdn' => $recipientPhone,
            'recipient_name' => $recipient?->full_name ?? (\Illuminate\Support\Facades\Cache::get('momo.holder.'.sha1($recipientPhone))['name'] ?? null),
            'amount' => $amount,
            'fee' => $fee,
            'currency' => config('mywallet.currency'),
            'note' => $note,
            'status' => Transfer::PENDING,
        ]);

        // Étape 1 : collecte du montant (+ frais) sur le compte MoMo de l'expéditeur
        $this->momo->start($transfer, 'collection', $sender->phone, $amount + $fee, $transfer->reference,
            message: __('messages.momo_transfer_out', ['name' => $recipient?->first_name ?? $recipientPhone], $sender->locale));

        return $transfer->fresh();
    }

    public function onMoMoResult(MoMoOperation $op): void
    {
        /** @var Transfer $transfer */
        $transfer = $op->operable;

        if ($op->product === 'collection') {
            if ($transfer->status !== Transfer::PENDING) {
                return;
            }
            if ($op->status === 'SUCCESSFUL') {
                $transfer->update(['status' => Transfer::COLLECTED, 'collected_at' => now()]);
                $this->startDisbursement($transfer); // Étape 2 automatique
            } else {
                $transfer->update([
                    'status' => in_array($op->status, ['EXPIRED', 'TIMEOUT']) ? Transfer::EXPIRED : Transfer::FAILED,
                    'failure_reason' => $op->reason,
                    'completed_at' => now(),
                ]);
                app(Notifier::class)->send($transfer->sender, 'transfer_failed', [
                    'amount' => $transfer->amount, 'name' => $this->recipientLabel($transfer),
                ], $transfer->reference);
            }

            return;
        }

        // Versement au destinataire
        if ($transfer->status !== Transfer::DISBURSING) {
            return;
        }
        if ($op->status === 'SUCCESSFUL') {
            $transfer->update(['status' => Transfer::SUCCESSFUL, 'failure_reason' => null, 'completed_at' => now()]);
            $notifier = app(Notifier::class);
            $notifier->send($transfer->sender, 'transfer_success', [
                'amount' => $transfer->amount, 'name' => $this->recipientLabel($transfer),
            ], $transfer->reference);
            $notifier->send($transfer->recipient, 'transfer_received', [
                'amount' => $transfer->amount, 'name' => $transfer->sender?->full_name ?? $transfer->sender_msisdn,
            ], $transfer->reference);

            return;
        }

        $transfer->update(['failure_reason' => $op->reason]);
        if ($transfer->disbursement_attempts < (int) Settings::get('momo.max_disbursement_attempts', 3)) {
            $this->startDisbursement($transfer->fresh());
        } else {
            // 3 échecs : remboursement automatique de l'expéditeur
            $this->refunds->createFor($transfer->fresh(), reason: __('messages.refund_reason_auto', ['attempts' => $transfer->disbursement_attempts]));
        }
    }

    public function startDisbursement(Transfer $transfer): void
    {
        $transfer->update([
            'status' => Transfer::DISBURSING,
            'disbursement_attempts' => $transfer->disbursement_attempts + 1,
        ]);

        $this->momo->start($transfer, 'disbursement', $transfer->recipient_msisdn, $transfer->amount, $transfer->reference,
            attempt: $transfer->disbursement_attempts,
            message: __('messages.momo_transfer_in', ['name' => $transfer->sender->first_name], $transfer->recipient?->locale));
    }

    private function recipientLabel(Transfer $transfer): string
    {
        return $transfer->recipient_name ?: $transfer->recipient?->full_name ?: '+'.$transfer->recipient_msisdn;
    }

    /** Relance manuelle par un admin (fonds collectés mais non versés). */
    public function adminRetry(Transfer $transfer): void
    {
        if (! in_array($transfer->status, [Transfer::COLLECTED, Transfer::REFUND_FAILED], true)) {
            throw new ApiException('TRANSFER_NOT_RETRYABLE');
        }
        $this->startDisbursement($transfer);
    }
}
