<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SavingsTransaction extends Model
{
    protected $fillable = [
        'reference', 'user_id', 'savings_account_id', 'type', 'amount', 'fee', 'currency', 'msisdn',
        'status', 'is_auto', 'balance_after', 'failure_reason', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'fee' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'is_auto' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function savingsAccount(): BelongsTo
    {
        return $this->belongsTo(SavingsAccount::class);
    }

    public function momoOperations(): MorphMany
    {
        return $this->morphMany(MoMoOperation::class, 'operable');
    }
}
