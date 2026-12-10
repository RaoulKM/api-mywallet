<?php

namespace App\Http\Resources\Savings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavingsTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'reference' => $this->reference,
            'type' => $this->type,
            'amount' => (float) $this->amount,
            'fee' => (float) $this->fee,
            'currency' => $this->currency,
            'msisdn' => $this->msisdn,
            'status' => $this->status,
            'status_label' => __('statuses.transaction.'.$this->status),
            'is_auto' => $this->is_auto,
            'balance_after' => $this->balance_after !== null ? (float) $this->balance_after : null,
            'failure_reason' => $this->failure_reason,
            'failure_message' => \App\Support\MoMoReason::message($this->failure_reason),
            'created_at' => $this->created_at,
            'completed_at' => $this->completed_at,
        ];
    }
}
