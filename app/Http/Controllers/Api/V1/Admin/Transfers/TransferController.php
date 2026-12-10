<?php

namespace App\Http\Controllers\Api\V1\Admin\Transfers;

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

/** Transfers: list, detail, retry and refund (back-office). */
class TransferController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['status' => 'nullable|string', 'q' => 'nullable|string', 'from' => 'nullable|date', 'to' => 'nullable|date']);

        return Transfer::with(['sender:id,first_name,last_name,phone', 'recipient:id,first_name,last_name,phone'])
            ->when($f['status'] ?? null, fn ($q, $v) => $q->whereIn('status', explode(',', $v)))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('reference', 'like', "%$s%")
                ->orWhere('sender_msisdn', 'like', "%$s%")->orWhere('recipient_msisdn', 'like', "%$s%")))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', \Carbon\Carbon::parse($v)->endOfDay()))
            ->latest()->paginate(25);
    }

    public function show(string $reference)
    {
        $t = Transfer::with(['sender', 'recipient', 'refunds.momoOperations', 'momoOperations.logs'])->where('reference', $reference)->firstOrFail();

        return $t;
    }

    public function retry(Request $request, string $reference, TransferService $service)
    {
        $t = Transfer::where('reference', $reference)->firstOrFail();
        $service->adminRetry($t);
        AdminAuditLog::record($request->user(), 'transfer.retry', $t);

        return response()->json(['message' => __('messages.transfer_retried'), 'transfer' => $t->fresh()]);
    }

    public function refund(Request $request, string $reference, RefundService $service)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $t = Transfer::where('reference', $reference)->firstOrFail();
        $refund = $service->createFor($t, $request->user(), $data['reason']);
        AdminAuditLog::record($request->user(), 'transfer.refund', $t, $data);

        return response()->json(['message' => __('messages.refund_started'), 'refund' => $refund]);
    }
}
