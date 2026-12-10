<?php

namespace App\Http\Controllers\Api\V1\Admin\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\MoMoOperation;
use App\Models\Refund;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Vue d'ensemble : KPIs, volumes sur 30 jours, alertes. */
    public function overview(Request $request)
    {
        $since = now()->subDays(30);
        $daily = Transfer::where('status', Transfer::SUCCESSFUL)->where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as count, SUM(amount) as volume')
            ->groupBy('day')->orderBy('day')->get();

        return response()->json([
            'currency' => config('mywallet.currency'),
            'users' => [
                'total' => User::count(),
                'active' => User::where('status', 'active')->count(),
                'suspended' => User::where('status', 'suspended')->count(),
                'new_30d' => User::where('created_at', '>=', $since)->count(),
            ],
            'savings' => [
                'total_balance' => (float) SavingsAccount::where('status', 'active')->sum('balance'),
                'accounts' => SavingsAccount::where('status', 'active')->count(),
                'libre' => SavingsAccount::where('status', 'active')->where('type', 'libre')->count(),
                'bloquee' => SavingsAccount::where('status', 'active')->where('type', 'bloquee')->count(),
                'deposits_30d' => (float) SavingsTransaction::where('type', 'deposit')->where('status', 'successful')->where('created_at', '>=', $since)->sum('amount'),
                'withdrawals_30d' => (float) SavingsTransaction::where('type', 'withdrawal')->where('status', 'successful')->where('created_at', '>=', $since)->sum('amount'),
            ],
            'transfers' => [
                'volume_30d' => (float) Transfer::where('status', Transfer::SUCCESSFUL)->where('created_at', '>=', $since)->sum('amount'),
                'count_30d' => Transfer::where('created_at', '>=', $since)->count(),
                'success_rate_30d' => $this->rate(Transfer::where('created_at', '>=', $since)),
                'fees_30d' => (float) Transfer::where('status', Transfer::SUCCESSFUL)->where('created_at', '>=', $since)->sum('fee'),
                'daily' => $daily,
            ],
            'alerts' => [
                'transfers_in_progress' => Transfer::whereIn('status', [Transfer::COLLECTED, Transfer::DISBURSING])->count(),
                'refunds_pending' => Refund::whereIn('status', ['pending', 'processing'])->count(),
                'refunds_failed' => Refund::where('status', 'failed')->count(),
                'momo_pending_over_10min' => MoMoOperation::where('status', 'PENDING')->where('created_at', '<', now()->subMinutes(10))->count(),
            ],
        ]);
    }

    private function rate($query): ?float
    {
        $total = (clone $query)->whereNotIn('status', [Transfer::PENDING])->count();
        if (! $total) {
            return null;
        }

        return round((clone $query)->where('status', Transfer::SUCCESSFUL)->count() * 100 / $total, 1);
    }
}
