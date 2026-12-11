<?php

namespace App\Console\Commands;

use App\Models\SavingsAccount;
use App\Services\Notifier;
use Illuminate\Console\Command;

class SavingsUnlockReminders extends Command
{
    protected $signature = 'savings:unlock-reminders {--days=3 : Days before the unlock date for the reminder}';
    protected $description = 'Notifies users when a locked savings unlocks soon (N days before) and on the unlock day';

    public function handle(Notifier $notifier): int
    {
        $soon = today()->addDays((int) $this->option('days'));
        $count = 0;

        $accounts = SavingsAccount::with('user')->where('status', 'active')->where('type', SavingsAccount::TYPE_BLOQUEE)
            ->where(fn ($q) => $q->whereDate('unlock_date', today())->orWhereDate('unlock_date', $soon))->get();

        foreach ($accounts as $account) {
            $today = $account->unlock_date->isSameDay(today());
            $type = $today ? 'savings_unlocked' : 'savings_unlock_soon';
            // once per account and type
            $already = $account->user->appNotifications()->where('type', $type)
                ->where('data->savings_id', $account->uuid)->exists();
            if ($already) {
                continue;
            }
            $notifier->send($account->user, $type, [
                'savings' => $account->name, 'savings_id' => $account->uuid, 'date' => $account->unlock_date->toDateString(),
            ]);
            $count++;
        }
        $this->info("$count reminder(s) sent.");

        return self::SUCCESS;
    }
}
