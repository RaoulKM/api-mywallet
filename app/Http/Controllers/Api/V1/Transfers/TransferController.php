<?php

namespace App\Http\Controllers\Api\V1\Transfers;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Transfers\TransferResource;
use App\Models\Transfer;
use App\Models\User;
use App\Services\TransferService;
use App\Services\MoMo\MoMoClient;
use App\Support\Phone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;

class TransferController extends Controller
{
    public function __construct(private TransferService $transfers) {}

    /** Vérifie le destinataire et calcule les frais avant confirmation. */
    public function preview(Request $request)
    {
        $data = $request->validate(['recipient_phone' => 'required|string', 'amount' => 'required|numeric|min:1']);
        $phone = Phone::normalize($data['recipient_phone']);
        Phone::assertMtn($phone, 'recipient_phone');
        $recipient = User::where('phone', $phone)->where('status', 'active')->first();
        $fee = $this->transfers->fee((float) $data['amount']);

        return response()->json([
            'recipient_phone' => $phone,
            'recipient_name' => Cache::get('momo.holder.'.sha1($phone))['name'] ?? $recipient?->full_name,
            'is_mywallet_user' => (bool) $recipient,
            'amount' => (float) $data['amount'],
            'fee' => $fee,
            'total' => (float) $data['amount'] + $fee,
            'currency' => config('mywallet.currency'),
        ]);
    }

    /**
     * Looks up a recipient while the number is typed: MyWallet account and MoMo account holder name.
     * The name is shown to the sender to confirm before paying.
     */
    public function recipient(Request $request, MoMoClient $momo)
    {
        $data = $request->validate(['phone' => 'required|string|max:20']);
        $phone = Phone::normalize($data['phone']);
        if (! Phone::isValid($phone)) {
            throw new ApiException('INVALID_RECIPIENT_PHONE');
        }
        Phone::assertMtn($phone, 'recipient_phone');
        if ($phone === $request->user()->phone) {
            throw new ApiException('SELF_TRANSFER');
        }

        $user = User::where('phone', $phone)->where('status', 'active')->first();
        $holder = Cache::remember('momo.holder.'.sha1($phone), now()->addMinutes(30), fn () => $momo->accountHolder($phone));
        if ($holder['status'] === 'unavailable') {
            Cache::forget('momo.holder.'.sha1($phone)); // retry next time
        }

        return response()->json([
            'phone' => $phone,
            'momo_status' => $holder['status'],
            'momo_name' => $holder['name'] ?? null,
            'mywallet_name' => $user?->full_name,
            'is_mywallet_user' => (bool) $user,
            'name' => $holder['name'] ?? $user?->full_name,
        ]);
    }

    /** Last people the user sent money to (for the contact picker). */
    public function recentRecipients(Request $request)
    {
        $rows = Transfer::where('sender_id', $request->user()->id)
            ->latest('created_at')->limit(60)->get(['recipient_msisdn', 'recipient_name', 'created_at'])
            ->unique('recipient_msisdn')->take(8)->values();

        return response()->json(['data' => $rows->map(fn ($t) => [
            'phone' => $t->recipient_msisdn,
            'name' => $t->recipient_name,
            'last_sent_at' => $t->created_at,
        ])]);
    }

    public function store(Request $request)
    {
        // PIN, or fingerprint (device_id + biometric_secret)
        $data = \App\Support\Confirm::fromRequest($request, [
            'recipient_phone' => 'required|string',
            'amount' => 'required|numeric|min:1',
            'note' => 'nullable|string|max:140',
        ]);
        $phone = Phone::normalize($data['recipient_phone']);
        if (! Phone::isValid($phone)) {
            throw new ApiException('INVALID_RECIPIENT_PHONE');
        }
        Phone::assertMtn($phone, 'recipient_phone');

        Phone::assertMtn($request->user()->phone);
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
