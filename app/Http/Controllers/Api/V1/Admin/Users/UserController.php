<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => 'nullable|string', 'status' => 'nullable|in:active,suspended,closed', 'per_page' => 'nullable|integer|max:100']);

        return User::query()
            ->withSum(['savingsAccounts as savings_total' => fn ($q) => $q->where('status', 'active')], 'balance')
            ->withCount('sentTransfers')
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('phone', 'like', "%$s%")
                ->orWhereRaw('LOWER(first_name) LIKE ?', ['%'.mb_strtolower($s).'%'])
                ->orWhereRaw('LOWER(last_name) LIKE ?', ['%'.mb_strtolower($s).'%'])
                ->orWhereRaw('LOWER(email) LIKE ?', ['%'.mb_strtolower($s).'%'])))
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate($f['per_page'] ?? 25);
    }

    /** Fiche utilisateur (tiroir du back-office). */
    public function show(User $user)
    {
        return response()->json([
            'user' => $user->makeVisible('id_document_number'),
            'savings' => $user->savingsAccounts()->latest()->get(),
            'recent_transfers' => $user->sentTransfers()->latest()->limit(20)->get(),
            'recent_savings_transactions' => $user->savingsTransactions()->latest()->limit(20)->get(),
            'audit' => AdminAuditLog::with('admin:id,name')->where('target_type', 'user')->where('target_id', $user->id)->latest('created_at')->limit(20)->get(),
        ]);
    }

    public function suspend(Request $request, User $user)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $user->forceFill(['status' => 'suspended', 'suspension_reason' => $data['reason']])->save();
        $user->tokens()->delete();
        AdminAuditLog::record($request->user(), 'user.suspend', $user, $data);

        return response()->json(['message' => __('messages.user_suspended'), 'user' => $user]);
    }

    public function reactivate(Request $request, User $user)
    {
        $user->forceFill(['status' => 'active', 'suspension_reason' => null])->save();
        AdminAuditLog::record($request->user(), 'user.reactivate', $user);

        return response()->json(['message' => __('messages.user_reactivated'), 'user' => $user]);
    }
}
