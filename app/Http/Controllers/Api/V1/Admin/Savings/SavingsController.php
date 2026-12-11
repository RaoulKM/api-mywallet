<?php

namespace App\Http\Controllers\Api\V1\Admin\Savings;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\MoMoApiLog;
use App\Models\MoMoOperation;
use App\Models\Refund;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\Transfer;
use App\Services\RefundService;
use App\Services\TransferService;
use Illuminate\Http\Request;

/** Savings accounts, deposits and withdrawals (back-office). */
class SavingsController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['type' => 'nullable|in:libre,bloquee', 'status' => 'nullable|in:active,closed', 'q' => 'nullable|string']);

        return SavingsAccount::with('user:id,first_name,last_name,phone')
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->whereHas('user', fn ($u) => $u->where('phone', 'like', "%$s%")))
            ->latest()->paginate(25);
    }

    public function show(SavingsAccount $savings)
    {
        return $savings->load(['user:id,first_name,last_name,phone', 'transactions' => fn ($q) => $q->latest()->limit(100)]);
    }

    public function deposits(Request $request)
    {
        return SavingsTransaction::with(['user:id,first_name,last_name,phone', 'savingsAccount:id,name,type'])
            ->where('type', 'deposit')
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->latest()->paginate(25);
    }

    public function withdrawals(Request $request)
    {
        $f = $request->validate(['status' => 'nullable|string']);

        return SavingsTransaction::with(['user:id,first_name,last_name,phone', 'savingsAccount:id,name,type'])
            ->where('type', 'withdrawal')
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->latest()->paginate(25);
    }

    /** Détail d'un dépôt ou d'un retrait : client, épargne, appels MoMo liés. */
    public function transaction(string $reference)
    {
        $tx = SavingsTransaction::with([
            'user:id,first_name,last_name,phone,email,status',
            'savingsAccount:id,name,type,balance,goal_amount,unlock_date,status',
            'momoOperations.logs',
        ])->where('reference', $reference)->firstOrFail();

        $reason = $tx->failure_reason;

        return $tx->toArray() + [
            'failure_message' => $reason && config("errors.$reason") ? \App\Exceptions\ApiException::message($reason) : null,
        ];
    }
}
