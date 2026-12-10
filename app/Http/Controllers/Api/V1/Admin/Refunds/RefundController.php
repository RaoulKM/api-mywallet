<?php

namespace App\Http\Controllers\Api\V1\Admin\Refunds;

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

/** Refunds: list and retry (back-office). */
class RefundController extends Controller
{
    public function index(Request $request)
    {
        return Refund::with(['transfer:id,reference,recipient_msisdn,amount,status', 'user:id,first_name,last_name,phone'])
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->latest()->paginate(25);
    }

    public function retry(Request $request, string $reference, RefundService $service)
    {
        $refund = Refund::where('reference', $reference)->firstOrFail();
        $service->retry($refund);
        AdminAuditLog::record($request->user(), 'refund.retry', $refund);

        return response()->json(['message' => __('messages.refund_retried'), 'refund' => $refund->fresh()]);
    }
}
