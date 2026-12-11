<?php

namespace App\Http\Controllers\Api\V1\Admin\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\MoMoOperation;
use App\Models\Refund;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /** Vue d'ensemble : KPIs, volumes sur 30 jours, alertes. */
    public function overview(Request $request)
    {
        // Période : 7d | 30d (défaut) | month (mois en cours). Les clés *_30d gardent leur nom pour compatibilité.
        $period = in_array($request->query('period'), ['7d', '30d', 'month'], true) ? $request->query('period') : '30d';
        $since = match ($period) {
            '7d' => now()->subDays(7),
            'month' => now()->startOfMonth(),
            default => now()->subDays(30),
        };
        $prevSince = $since->copy()->sub(now()->diff($since));
        $daily = Transfer::where('status', Transfer::SUCCESSFUL)->where('created_at', '>=', $since)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as count, SUM(amount) as volume')
            ->groupBy('day')->orderBy('day')->get()->keyBy(fn ($r) => substr((string) $r->day, 0, 10));
        // Une entrée par jour de la période (0 les jours sans transfert), pour un graphique fidèle.
        $series = [];
        for ($d = $since->copy()->startOfDay(); $d->lte(now()); $d->addDay()) {
            $k = $d->toDateString();
            $series[] = ['day' => $k, 'count' => (int) ($daily[$k]->count ?? 0), 'volume' => (float) ($daily[$k]->volume ?? 0)];
        }
        $daily = $series;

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
            'period' => $period,
            'changes' => [
                'volume' => $this->change(
                    (float) Transfer::where('status', Transfer::SUCCESSFUL)->where('created_at', '>=', $since)->sum('amount'),
                    (float) Transfer::where('status', Transfer::SUCCESSFUL)->whereBetween('created_at', [$prevSince, $since])->sum('amount'),
                ),
                'savings' => $this->change(
                    (float) SavingsTransaction::where('type', 'deposit')->where('status', 'successful')->where('created_at', '>=', $since)->sum('amount')
                        - (float) SavingsTransaction::where('type', 'withdrawal')->where('status', 'successful')->where('created_at', '>=', $since)->sum('amount'),
                    (float) SavingsTransaction::where('type', 'deposit')->where('status', 'successful')->whereBetween('created_at', [$prevSince, $since])->sum('amount')
                        - (float) SavingsTransaction::where('type', 'withdrawal')->where('status', 'successful')->whereBetween('created_at', [$prevSince, $since])->sum('amount'),
                ),
                'fees' => $this->change(
                    (float) Transfer::where('status', Transfer::SUCCESSFUL)->where('created_at', '>=', $since)->sum('fee'),
                    (float) Transfer::where('status', Transfer::SUCCESSFUL)->whereBetween('created_at', [$prevSince, $since])->sum('fee'),
                ),
            ],
            'signups_7d' => [
                'count' => User::where('created_at', '>=', now()->subDays(7))->count(),
                'change' => $this->change(
                    User::where('created_at', '>=', now()->subDays(7))->count(),
                    User::whereBetween('created_at', [now()->subDays(14), now()->subDays(7)])->count(),
                ),
            ],
            'momo' => [
                'success_rate' => $this->momoRate($since),
                'pending' => MoMoOperation::where('status', 'PENDING')->count(),
                'target' => 98,
            ],
            'savings_split' => [
                'bloquee' => (float) SavingsAccount::where('status', 'active')->where('type', 'bloquee')->sum('balance'),
                'libre' => (float) SavingsAccount::where('status', 'active')->where('type', 'libre')->sum('balance'),
                'goal_reached' => SavingsAccount::where('status', 'active')->whereNotNull('goal_amount')->whereColumn('balance', '>=', 'goal_amount')->count(),
                'closed' => SavingsAccount::where('status', '!=', 'active')->count(),
                'bloquee_count' => SavingsAccount::where('status', 'active')->where('type', 'bloquee')->count(),
                'libre_count' => SavingsAccount::where('status', 'active')->where('type', 'libre')->count(),
            ],
            'feed' => [
                'new_users_today' => User::where('created_at', '>=', now()->startOfDay())->count(),
                'last_signup_at' => User::max('created_at'),
                'pending_payments' => MoMoOperation::where('status', 'PENDING')->count(),
                'refunds_done' => Refund::where('status', 'successful')->where('updated_at', '>=', $since)->count(),
                'last_admin_login' => optional(Admin::whereNotNull('last_login_at')->orderByDesc('last_login_at')->first(['name', 'last_login_at']))->only(['name', 'last_login_at']),
            ],
            'activity' => AdminAuditLog::with('admin:id,name')->latest('created_at')->limit(8)
                ->get(['id', 'admin_id', 'action', 'target_type', 'target_id', 'data', 'created_at']),
            'admins_online' => $this->adminsOnline(),
        ]);
    }

    private function change(float $now, float $before): ?float
    {
        if ($before == 0.0) {
            return null;
        }

        return round(($now - $before) * 100 / abs($before), 1);
    }

    private function momoRate(Carbon $since): ?float
    {
        $final = MoMoOperation::where('created_at', '>=', $since)->whereIn('status', MoMoOperation::FINAL_STATUSES)->count();
        if (! $final) {
            return null;
        }

        return round(MoMoOperation::where('created_at', '>=', $since)->where('status', 'SUCCESSFUL')->count() * 100 / $final, 1);
    }

    /** Admins actifs : jeton utilisé dans les 15 dernières minutes. */
    private function adminsOnline(): array
    {
        $recent = DB::table('personal_access_tokens')
            ->where('tokenable_type', (new Admin)->getMorphClass())
            ->where('last_used_at', '>=', now()->subMinutes(15))
            ->pluck('tokenable_id')->unique();

        return Admin::where('status', '!=', 'disabled')->orderBy('name')->get(['id', 'name', 'email', 'role'])
            ->map(fn ($a) => $a->only(['id', 'name', 'email', 'role']) + ['online' => $recent->contains($a->id)])
            ->sortByDesc('online')->values()->take(6)->all();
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
