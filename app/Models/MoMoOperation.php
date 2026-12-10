<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MoMoOperation extends Model
{
    protected $table = 'momo_operations';

    public const FINAL_STATUSES = ['SUCCESSFUL', 'FAILED', 'EXPIRED', 'TIMEOUT'];

    protected $fillable = [
        'reference_id', 'product', 'kind', 'operable_type', 'operable_id', 'msisdn', 'amount', 'currency',
        'external_id', 'payer_message', 'payee_note', 'status', 'financial_transaction_id', 'reason',
        'attempt', 'poll_count', 'last_polled_at', 'callback_received_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'last_polled_at' => 'datetime',
            'callback_received_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function operable(): MorphTo
    {
        return $this->morphTo();
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MoMoApiLog::class, 'momo_operation_id');
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL_STATUSES, true);
    }
}
