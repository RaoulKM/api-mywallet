<?php

namespace App\Console\Commands;

use App\Models\SavingsAccount;
use App\Services\SavingsService;
use Illuminate\Console\Command;

class RunAutoDeposits extends Command
{
    protected $signature = 'savings:auto-deposits';
    protected $description = 'Starts the monthly automatic savings deposits that are due (requesttopay to the customer)';

    public function handle(SavingsService $service): int
    {
        $due = SavingsAccount::with('user')->where('status', 'active')->where('auto_deposit_enabled', true)
            ->whereDate('next_auto_deposit_on', '<=', today())->get();

        foreach ($due as $account) {
            try {
                if ($account->user->isActive()) {
                    $service->deposit($account->user, $account, (float) $account->auto_deposit_amount, isAuto: true);
                }
            } catch (\Throwable $e) {
                $this->error("{$account->uuid} : {$e->getMessage()}");
            }
            $account->update(['next_auto_deposit_on' => SavingsService::nextAutoDepositDate($account->auto_deposit_day, today())]);
        }
        $this->info($due->count().' automatic deposit(s) started.');

        return self::SUCCESS;
    }
}
