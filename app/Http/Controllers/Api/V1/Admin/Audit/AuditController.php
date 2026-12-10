<?php

namespace App\Http\Controllers\Api\V1\Admin\Audit;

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

/** Administrator audit trail. */
class AuditController extends Controller
{
    public function index(Request $request)
    {
        return AdminAuditLog::with('admin:id,name')
            ->when($request->query('action'), fn ($q, $action) => $q->where('action', $action))
            ->latest('created_at')
            ->paginate(min(100, max(1, (int) $request->query('per_page', 50))));
    }
}
