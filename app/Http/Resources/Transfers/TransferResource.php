<?php

namespace App\Http\Resources\Transfers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'recipient_phone' => $this->recipient_msisdn,
            'recipient_name' => $this->recipient_name,
            'sender_phone' => $this->sender_msisdn,
            'amount' => (float) $this->amount,
            'fee' => (float) $this->fee,
            'total' => (float) $this->amount + (float) $this->fee,
            'currency' => $this->currency,
            'note' => $this->note,
            'status' => $this->status,
            'status_label' => __('statuses.transfer.'.$this->status),
            'disbursement_attempts' => $this->disbursement_attempts,
            'failure_reason' => $this->failure_reason,
            'failure_message' => \App\Support\MoMoReason::message($this->failure_reason),
            'created_at' => $this->created_at,
            'collected_at' => $this->collected_at,
            'completed_at' => $this->completed_at,
            'refunds' => $this->whenLoaded('refunds', fn () => $this->refunds->map->only(['reference', 'amount', 'status', 'attempts', 'completed_at'])),
        ];
    }
}
