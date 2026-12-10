<?php

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Transfers\TransferResource;
use App\Models\Transfer;
use App\Models\User;
use App\Services\TransferService;
use App\Support\Phone;
use Illuminate\Http\Request;

class TransferController extends Controller
{
    public function __construct(private TransferService $transfers) {}

    /** Vérifie le destinataire et calcule les frais avant confirmation. */
    public function preview(Request $request)
    {
        $data = $request->validate(['recipient_phone' => 'required|string', 'amount' => 'required|numeric|min:1']);
        $phone = Phone::normalize($data['recipient_phone']);
        $recipient = User::where('phone', $phone)->where('status', 'active')->first();
        $fee = $this->transfers->fee((float) $data['amount']);

        return response()->json([
            'recipient_phone' => $phone,
            'recipient_name' => $recipient?->full_name,
            'is_mywallet_user' => (bool) $recipient,
            'amount' => (float) $data['amount'],
            'fee' => $fee,
            'total' => (float) $data['amount'] + $fee,
            'currency' => config('mywallet.currency'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'recipient_phone' => 'required|string',
            'amount' => 'required|numeric|min:1',
            'note' => 'nullable|string|max:140',
            'pin' => 'required|digits_between:4,6',
        ]);
        if (! $request->user()->checkPin($data['pin'])) {
            throw new ApiException('INVALID_PIN');
        }
        $phone = Phone::normalize($data['recipient_phone']);
        if (! Phone::isValid($phone)) {
            throw new ApiException('INVALID_RECIPIENT_PHONE');
        }

        $transfer = $this->transfers->create($request->user(), $phone, (float) $data['amount'], $data['note'] ?? null);

        return (new TransferResource($transfer))->additional([
            'message' => __('messages.transfer_confirm_on_phone'),
        ])->response()->setStatusCode(202);
    }

    public function show(Request $request, Transfer $transfer)
    {
        if (! in_array($request->user()->id, [$transfer->sender_id, $transfer->recipient_id], true)) {
            throw new ApiException('NOT_FOUND');
        }

        if (! in_array($transfer->status, [Transfer::SUCCESSFUL, Transfer::FAILED, Transfer::EXPIRED, Transfer::REFUNDED, Transfer::REFUND_FAILED], true)) {
            $momo = app(\App\Services\MoMo\MoMoOperationService::class);
            $momo->refreshFor($transfer);
            $transfer->refunds()->whereIn('status', ['pending', 'processing'])->get()->each(fn ($r) => $momo->refreshFor($r));
            $transfer->refresh();
        }

        return new TransferResource($transfer->load('refunds'));
    }
}
