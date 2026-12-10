<?php

namespace App\Http\Controllers\Api\V1\Admin\MoMo;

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

/** Mobile Money call log (back-office). */
class MoMoLogController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['product' => 'nullable|in:collection,disbursement', 'errors_only' => 'nullable|boolean', 'q' => 'nullable|string']);

        return MoMoApiLog::with('operation:id,reference_id,external_id,status,kind')
            ->when($f['product'] ?? null, fn ($q, $v) => $q->where('product', $v))
            ->when($f['errors_only'] ?? false, fn ($q) => $q->where(fn ($w) => $w->whereNull('response_status')->orWhere('response_status', '>=', 400)))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->whereHas('operation', fn ($o) => $o->where('external_id', 'like', "%$s%")->orWhere('reference_id', $s)))
            ->latest('created_at')->paginate(50);
    }

    public function show(MoMoOperation $operation)
    {
        return $operation->load('logs', 'operable');
    }

    /** Re-asks MoMo for the status of one operation right now. */
    public function refresh(MoMoOperation $operation)
    {
        $operation = app(\App\Services\MoMo\MoMoOperationService::class)->refresh($operation);

        return $operation->load('logs');
    }
}
