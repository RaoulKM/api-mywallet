<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\MoMoOperation;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\User;
use App\Services\MoMo\MoMoOperationService;
use App\Services\Notifier;
use App\Support\Reference;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SavingsService
{
    public function __construct(private MoMoOperationService $momo) {}

    public function deposit(User $user, SavingsAccount $account, float $amount, ?string $msisdn = null, bool $isAuto = false): SavingsTransaction
    {
        $this->assertUsable($user, $account);
        $min = (float) Settings::get('limits.deposit_min');
        if ($amount < $min) {
            throw new ApiException('DEPOSIT_TOO_LOW', ['min' => $min]);
        }

        $tx = SavingsTransaction::create([
            'reference' => Reference::make('DEP'),
            'user_id' => $user->id,
            'savings_account_id' => $account->id,
            'type' => 'deposit',
            'amount' => $amount,
            'currency' => $account->currency,
            'msisdn' => $msisdn ?? $user->phone,
            'status' => 'pending',
            'is_auto' => $isAuto,
        ]);

        $this->momo->start($tx, 'collection', $tx->msisdn, $amount, $tx->reference, message: __('messages.momo_deposit', ['name' => $account->name], $user->locale));

        return $tx->fresh();
    }

    public function withdraw(User $user, SavingsAccount $account, float $amount): SavingsTransaction
    {
        $this->assertUsable($user, $account);
        if ($user->sensitiveOpsLocked()) {
            throw new ApiException('ACCOUNT_SECURITY_LOCK');
        }
        if ($account->isLocked()) {
            throw new ApiException('SAVINGS_LOCKED', ['date' => $account->unlock_date->toDateString()]);
        }
        $max = (float) Settings::get('limits.withdrawal_max');
        if ($amount > $max) {
            throw new ApiException('WITHDRAWAL_TOO_HIGH', ['max' => $max]);
        }

        // Le montant est réservé (débité) tout de suite, puis recrédité si MoMo échoue.
        $tx = DB::transaction(function () use ($user, $account, $amount) {
            $locked = SavingsAccount::whereKey($account->id)->lockForUpdate()->first();
            if ((float) $locked->balance < $amount) {
                throw new ApiException('INSUFFICIENT_BALANCE');
            }
            $locked->decrement('balance', $amount);

            return SavingsTransaction::create([
                'reference' => Reference::make('WDR'),
                'user_id' => $user->id,
                'savings_account_id' => $account->id,
                'type' => 'withdrawal',
                'amount' => $amount,
                'currency' => $account->currency,
                'msisdn' => $user->phone, // toujours vers le propre numéro de l'utilisateur
                'status' => 'pending',
                'balance_after' => $locked->fresh()->balance,
            ]);
        });

        $this->momo->start($tx, 'disbursement', $tx->msisdn, $amount, $tx->reference, message: __('messages.momo_withdrawal', ['name' => $account->name], $user->locale));

        return $tx->fresh();
    }

    public function onMoMoResult(MoMoOperation $op): void
    {
        /** @var SavingsTransaction $tx */
        $tx = $op->operable;
        if ($tx->status !== 'pending') {
            return;
        }
        $ok = $op->status === 'SUCCESSFUL';

        $before = (float) SavingsAccount::whereKey($tx->savings_account_id)->value('balance');

        DB::transaction(function () use ($tx, $op, $ok) {
            $account = SavingsAccount::whereKey($tx->savings_account_id)->lockForUpdate()->first();

            if ($tx->type === 'deposit' && $ok) {
                $account->increment('balance', $tx->amount);
            }
            if ($tx->type === 'withdrawal' && ! $ok) {
                $account->increment('balance', $tx->amount); // recrédit
            }

            $tx->update([
                'status' => $ok ? 'successful' : (in_array($op->status, ['EXPIRED', 'TIMEOUT']) ? 'expired' : 'failed'),
                'failure_reason' => $ok ? null : $op->reason,
                'balance_after' => $account->fresh()->balance,
                'completed_at' => now(),
            ]);
        });

        $this->notifyResult($tx->fresh(['savingsAccount', 'user']), $ok, $before);
    }

    /** Notification after a deposit / withdrawal, plus goal milestones (50 %, 75 %, reached). */
    private function notifyResult(SavingsTransaction $tx, bool $ok, float $before): void
    {
        $notifier = app(Notifier::class);
        $account = $tx->savingsAccount;
        $data = ['amount' => $tx->amount, 'savings' => $account->name];

        if ($tx->type === 'withdrawal') {
            $notifier->send($tx->user, $ok ? 'withdrawal_success' : 'withdrawal_failed', $data, $tx->reference);

            return;
        }
        if (! $ok) {
            if ($tx->is_auto) {
                $notifier->send($tx->user, 'auto_deposit_failed', $data, $tx->reference);
            }

            return;
        }
        $notifier->send($tx->user, $tx->is_auto ? 'auto_deposit' : 'deposit_success', $data, $tx->reference);

        $goal = (float) $account->goal_amount;
        if ($goal <= 0) {
            return;
        }
        $after = (float) $account->balance;
        if ($before < $goal && $after >= $goal) {
            $notifier->send($tx->user, 'goal_reached', ['savings' => $account->name, 'goal' => $goal]);

            return;
        }
        foreach ([75, 50] as $step) {
            $mark = $goal * $step / 100;
            if ($before < $mark && $after >= $mark) {
                $notifier->send($tx->user, 'goal_progress', ['savings' => $account->name, 'percent' => $step, 'left' => $goal - $after]);

                return;
            }
        }
    }

    /** Calcule la prochaine date de dépôt automatique. */
    public static function nextAutoDepositDate(int $day, ?Carbon $from = null): Carbon
    {
        $from ??= now();
        $candidate = $from->copy()->startOfDay()->day(min($day, 28));

        return $candidate->lte($from->copy()->startOfDay()) ? $candidate->addMonthNoOverflow() : $candidate;
    }

    private function assertUsable(User $user, SavingsAccount $account): void
    {
        if ($account->user_id !== $user->id) {
            throw new ApiException('NOT_FOUND');
        }
        if (! $user->isActive()) {
            throw new ApiException('ACCOUNT_SUSPENDED');
        }
        if ($account->status !== 'active') {
            throw new ApiException('SAVINGS_CLOSED');
        }
    }
}
