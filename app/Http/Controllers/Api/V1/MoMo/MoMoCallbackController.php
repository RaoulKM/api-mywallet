<?php

namespace App\Http\Controllers\Api\V1\MoMo;

use App\Http\Controllers\Controller;
use App\Models\MoMoApiLog;
use App\Models\MoMoOperation;
use App\Services\MoMo\MoMoOperationService;
use Illuminate\Http\Request;

/**
 * Callback MoMo (X-Callback-Url). Le contenu n'est pas considéré comme fiable :
 * on journalise puis on relit le statut directement auprès de l'API MoMo.
 */
class MoMoCallbackController extends Controller
{
    public function __invoke(Request $request, string $referenceId, MoMoOperationService $service)
    {
        $op = MoMoOperation::where('reference_id', $referenceId)->first();

        MoMoApiLog::create([
            'momo_operation_id' => $op?->id,
            'product' => $op?->product ?? 'unknown',
            'method' => $request->method(),
            'endpoint' => '/callback/'.$referenceId,
            'request_body' => $request->all(),
            'response_status' => 200,
            'direction' => 'callback',
        ]);

        if ($op && ! $op->isFinal()) {
            $op->update(['callback_received_at' => now()]);
            $service->refresh($op);
        }

        return response()->json(['received' => true]);
    }
}
