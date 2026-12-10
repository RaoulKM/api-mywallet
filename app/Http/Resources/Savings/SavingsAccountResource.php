<?php

namespace App\Http\Resources\Savings;

use App\Http\Resources\Savings\SavingsTransactionResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavingsAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'type' => $this->type,
            'type_label' => __('statuses.savings_type.'.$this->type),
            'balance' => (float) $this->balance,
            'currency' => $this->currency,
            'goal_amount' => $this->goal_amount ? (float) $this->goal_amount : null,
            'progress_percent' => $this->progressPercent(),
            'unlock_date' => $this->unlock_date?->toDateString(),
            'is_locked' => $this->isLocked(),
            'can_withdraw' => ! $this->isLocked() && (float) $this->balance > 0 && $this->status === 'active',
            'auto_deposit' => [
                'enabled' => $this->auto_deposit_enabled,
                'amount' => $this->auto_deposit_amount ? (float) $this->auto_deposit_amount : null,
                'day' => $this->auto_deposit_day,
                'next_on' => $this->next_auto_deposit_on?->toDateString(),
            ],
            'status' => $this->status,
            'created_at' => $this->created_at,
            'transactions' => SavingsTransactionResource::collection($this->whenLoaded('transactions')),
        ];
    }
}
