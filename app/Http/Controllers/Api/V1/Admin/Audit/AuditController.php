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
    public function index()
    {
        return AdminAuditLog::with('admin:id,name')->latest('created_at')->paginate(50);
    }
}
